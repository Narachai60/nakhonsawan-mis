<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OpdDiseaseRankController extends Controller
{
    /*
     * HOSxP XE PostgreSQL
     */
    private string $connection = 'pgsql';

    public function index(Request $request)
    {
        $today = Carbon::now('Asia/Bangkok');

        return view('opd.disease-rank', [
            'startDate' => $request->query(
                'start_date',
                $this->fiscalYearStart($today)->toDateString()
            ),
            'endDate' => $request->query(
                'end_date',
                $today->toDateString()
            ),
        ]);
    }

    public function data(Request $request)
    {
        try {
            $today = Carbon::now('Asia/Bangkok');

            $startDate = $this->safeDate(
                $request->query('start_date'),
                $this->fiscalYearStart($today)->toDateString()
            );

            $endDate = $this->safeDate(
                $request->query('end_date'),
                $today->toDateString()
            );

            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }

            $rankingBy = $this->safeRankingBy(
                $request->query('ranking_by')
            );

            /*
             * Query หลักใช้ PDX จาก vn_stat และแบ่งตามกลุ่มโรค 299 กลุ่ม
             * ตาม Mapping ที่คุณส่งมา
             *
             * ใช้เมธอดกลางเดียวกับ DashboardController เพื่อให้
             * หน้า Dashboard และหน้ารายงานอันดับกลุ่มโรค OPD
             * แสดงผลจาก Logic / Cache ชุดเดียวกัน
             */
            $dashboard = $this->getDashboardData(
                $startDate,
                $endDate,
                $rankingBy
            );

            return response()->json([
                'ok' => true,

                'filters' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'ranking_by' => $rankingBy,
                    'updated_at' => Carbon::now('Asia/Bangkok')
                        ->format('d/m/Y H:i:s'),
                ],

                /*
                 * ส่งเฉพาะสถิติรวม
                 * ไม่มี HN, VN, CID หรือข้อมูลผู้ป่วยรายบุคคล
                 */
                'summary' => $dashboard['summary'],
                'top10' => $dashboard['top10'],
                'all_rows' => $dashboard['all_rows'],
            ]);
        } catch (\Throwable $e) {
            Log::error('OPD disease rank dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดรายงานอันดับโรค OPD',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * ข้อมูลอันดับกลุ่มโรคสำหรับใช้ร่วมกันทั้งหน้าอันดับโรค OPD
     * และ Dashboard หลัก
     *
     * ส่งกลับ summary, top10 และ all_rows โดยไม่มีข้อมูลผู้ป่วยรายบุคคล
     */
    public function getDashboardData(
        string $startDate,
        string $endDate,
        string $rankingBy = 'visit'
    ): array {
        $today = Carbon::now('Asia/Bangkok');

        $startDate = $this->safeDate(
            $startDate,
            $this->fiscalYearStart($today)->toDateString()
        );

        $endDate = $this->safeDate(
            $endDate,
            $today->toDateString()
        );

        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $rankingBy = $this->safeRankingBy($rankingBy);

        /*
         * Cache เก็บเฉพาะผล Query ดิบ เพราะสามารถนำไปเรียงได้ทั้ง
         * ตามจำนวนครั้ง (visit) และจำนวนคน (person) โดยไม่ต้อง Query ซ้ำ
         */
        $cacheKey = 'opd_disease_rank_v1_' . md5(json_encode([
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]));

        $rows = Cache::remember(
            $cacheKey,
            now()->addSeconds(120),
            function () use ($startDate, $endDate) {
                return $this->rowsToArray(
                    DB::connection($this->connection)->select(
                        $this->rankingSql(),
                        [
                            'start_date' => $startDate,
                            'end_date' => $endDate,
                        ]
                    )
                );
            }
        );

        return $this->buildDashboardData($rows, $rankingBy);
    }

    private function fiscalYearStart(Carbon $date): Carbon
    {
        $year = $date->month >= 10
            ? $date->year
            : $date->year - 1;

        return Carbon::create($year, 10, 1, 0, 0, 0, 'Asia/Bangkok');
    }

    private function safeDate(?string $date, string $fallback): string
    {
        try {
            if (empty($date)) {
                return $fallback;
            }

            return Carbon::parse($date)->toDateString();
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    private function safeRankingBy(?string $rankingBy): string
    {
        return $rankingBy === 'person'
            ? 'person'
            : 'visit';
    }

    private function rowsToArray(array $rows): array
    {
        return collect($rows)
            ->map(fn ($row) => (array) $row)
            ->values()
            ->all();
    }

    /*
     |--------------------------------------------------------------------------
     | SQL อันดับกลุ่มโรค OPD
     |--------------------------------------------------------------------------
     |
     | อ้างอิง Mapping กลุ่มโรค 1-299 ที่คุณส่งมาโดยตรง
     |
     | เงื่อนไข:
     | - ใช้ ovst + vn_stat
     | - ใช้ PDX จาก vn_stat.pdx
     | - เฉพาะ OPD: ovst.an IS NULL
     | - นับ Visit ไม่ซ้ำด้วย VN
     | - นับผู้ป่วยไม่ซ้ำด้วย HN ภายในแต่ละกลุ่มโรค
     |
     | หมายเหตุ:
     | patient ถูก Join ไว้ตาม SQL ต้นฉบับ แม้ Query นี้ไม่ได้ Select ข้อมูลบุคคล
     */

    private function rankingSql(): string
    {
        return <<<'SQL'
WITH disease_group AS (
    SELECT generate_series(1, 299) AS dx
),
base AS (
    SELECT
        ovst.vn,
        ovst.hn,
        vn_stat.pdx AS icd10_number,
        case when vn_stat.pdx like 'A00%' then 1 
when vn_stat.pdx like 'A01%' then 2
when vn_stat.pdx like 'A03%' then 3
when vn_stat.pdx like 'A06%' then 4
when vn_stat.pdx like 'A09%' then 5
when (vn_stat.pdx like 'A02%' or (vn_stat.pdx between 'A04' and 'A059') 
or (vn_stat.pdx between 'A07' and 'A089')) then 6
when vn_stat.pdx between 'A15' and 'A169' then 7
when vn_stat.pdx between 'A17' and 'A199' then 8
when vn_stat.pdx like 'A20%' then 9
when vn_stat.pdx like 'A23%' then 10
when vn_stat.pdx like 'A30%' then 11
when vn_stat.pdx like 'A33%' then 12
when vn_stat.pdx between 'A34' and 'A359' then 13
when vn_stat.pdx like 'A36%' then 14
when vn_stat.pdx like 'A37%' then 15
when vn_stat.pdx like 'A39%' then 16
when vn_stat.pdx between 'A40' and 'A419' then 17
when (vn_stat.pdx like 'A38%' or (vn_stat.pdx between 'A21' and 'A229') 
or (vn_stat.pdx between 'A24' and 'A289') or (vn_stat.pdx between 'A31' and 'A329')
or (vn_stat.pdx between 'A42' and 'A499')) then 18
when vn_stat.pdx like 'A50%' then 19
when vn_stat.pdx like 'A51%' then 20
when vn_stat.pdx between 'A52' and 'A539' then 21
when vn_stat.pdx like 'A54%' then 22
when vn_stat.pdx between 'A55' and 'A569' then 23
when vn_stat.pdx between 'A57' and 'A649' then 24
when vn_stat.pdx like 'A68%' then 25
when vn_stat.pdx like 'A71%' then 26
when vn_stat.pdx like 'A75%' then 27
when vn_stat.pdx like 'A80%' then 28
when vn_stat.pdx like 'A82%' then 29
when vn_stat.pdx between 'A83' and 'A869' then 30
when vn_stat.pdx like 'A95%' then 31
when ((vn_stat.pdx between 'A90' and 'A949') 
or (vn_stat.pdx between 'A96' and 'A999')) then 32
when vn_stat.pdx like 'B00%' then 33
when vn_stat.pdx between 'B01' and 'B029' then 34
when vn_stat.pdx like 'B05%' then 35
when vn_stat.pdx like 'B06%' then 36
when vn_stat.pdx like 'B16%' then 37
when (vn_stat.pdx like 'B15%' or (vn_stat.pdx between 'B17' and 'B199')) then 38
when vn_stat.pdx between 'B20' and 'B249' then 39
when vn_stat.pdx like 'B26%' then 40
when (vn_stat.pdx like 'A81%' or (vn_stat.pdx between 'A87' and 'A899')
or (vn_stat.pdx between 'B03' and 'B049') or (vn_stat.pdx between 'B07' and 'B099')
or (vn_stat.pdx between 'B27' and 'B349') or (vn_stat.pdx like 'B25%')) then 41
when vn_stat.pdx between 'B35' and 'B499' then 42
when vn_stat.pdx between 'B50' and 'B549' then 43
when vn_stat.pdx like 'B55%' then 44
when vn_stat.pdx between 'B56' and 'B579' then 45
when vn_stat.pdx like 'B65%' then 46
when vn_stat.pdx like 'B66%' then 47
when vn_stat.pdx like 'B67%' then 48
when vn_stat.pdx like 'B72%' then 49
when vn_stat.pdx like 'B73%' then 50 
when vn_stat.pdx like 'B74%' then 51
when vn_stat.pdx like 'B76%' then 52
when (vn_stat.pdx like 'B75%' or (vn_stat.pdx between 'B68' and 'B719')
or (vn_stat.pdx between 'B77' and 'B839')) then 53
when vn_stat.pdx like 'B90%' then 54
when vn_stat.pdx like 'B91%' then 55
when vn_stat.pdx like 'B92%' then 56
when (vn_stat.pdx like 'A74%' or (vn_stat.pdx like 'B94%') or (vn_stat.pdx like 'B99%')
or (vn_stat.pdx between 'A65' and 'A679') or (vn_stat.pdx between 'A69' and 'A70.9')
or (vn_stat.pdx between 'A77' and 'A799') or (vn_stat.pdx like 'A74%') or (vn_stat.pdx between 'B58' and 'B60.9')
or (vn_stat.pdx between 'B85' and 'B899') or (vn_stat.pdx like 'B64%') or (vn_stat.pdx like 'B94%')
or (vn_stat.pdx like 'B99%')) then 57
when vn_stat.pdx between 'C00' and 'C149' then 58
when vn_stat.pdx like 'C15%' then 59
when vn_stat.pdx like 'C16%' then 60
when vn_stat.pdx like 'C18%' then 61
when vn_stat.pdx between 'C19' and 'C21.9' then 62
when vn_stat.pdx like 'C22%' then 63
when vn_stat.pdx like 'C25%' then 64
when (vn_stat.pdx like 'C17%' or (vn_stat.pdx like 'C26%')
or (vn_stat.pdx between 'C23' and 'C249')) then 65
when vn_stat.pdx like 'C32%' then 66
when vn_stat.pdx between 'C33' and 'C349' then 67
when (vn_stat.pdx between 'C30' and 'C319' or (vn_stat.pdx between 'C37' and 'C399')) then 68
when vn_stat.pdx between 'C40' and 'C419' then 69
when vn_stat.pdx like 'C43%' then 70
when vn_stat.pdx like 'C44%' then 71
when vn_stat.pdx between 'C45' and 'C499' then 72
when vn_stat.pdx like 'C50%' then 73
when vn_stat.pdx like 'C53%' then 74
when vn_stat.pdx between 'C54' and 'C559' then 75
when (vn_stat.pdx between 'C51' and 'C529' or (vn_stat.pdx between 'C56' and 'C589')) then 76
when vn_stat.pdx like 'C61%' then 77
when (vn_stat.pdx like 'C60%' or (vn_stat.pdx between 'C62' and 'C639')) then 78
when vn_stat.pdx like 'C67%' then 79
when (vn_stat.pdx like 'C68%' or (vn_stat.pdx between 'C64' and 'C669')) then 80
when vn_stat.pdx like 'C69%' then 81
when vn_stat.pdx like 'C71%' then 82
when (vn_stat.pdx like 'C70%' or (vn_stat.pdx like 'C72%')) then 83
when (vn_stat.pdx like 'C97%' or (vn_stat.pdx between 'C73' and 'C809')) then 84
when vn_stat.pdx like 'C81%' then 85
when vn_stat.pdx between 'C82' and 'C859' then 86
when vn_stat.pdx between 'C91' and 'C959' then 87
when (vn_stat.pdx like 'C96%' or (vn_stat.pdx like 'C88%') or (vn_stat.pdx like 'C80%')) then 88
when vn_stat.pdx like 'D06%' then 89
when vn_stat.pdx between 'D22' and 'D239' then 90
when vn_stat.pdx like 'D24%' then 91
when vn_stat.pdx like 'D25%' then 92
when vn_stat.pdx like 'D27%' then 93
when vn_stat.pdx like 'D30%' then 94
when vn_stat.pdx like 'D33%' then 95
when (vn_stat.pdx like 'D26%' or (vn_stat.pdx between 'D00' and 'D059') 
or (vn_stat.pdx like 'D07%') or (vn_stat.pdx between 'D09' and 'D219') or (vn_stat.pdx between 'D28' and 'D299')
or (vn_stat.pdx between 'D31' and 'D329') or (vn_stat.pdx between 'D34' and 'D489')) then 96
when vn_stat.pdx like 'D50%' then 97
when ((vn_stat.pdx between 'D51' and 'D539') or (vn_stat.pdx between 'D55' and 'D649')) then 98
when vn_stat.pdx between 'D64' and 'D779' then 99
when ((vn_stat.pdx between 'D80' and 'D849') or (vn_stat.pdx like 'D86%') or (vn_stat.pdx like 'D89%')) then 100
when vn_stat.pdx between 'E00' and 'E029' then 101
when vn_stat.pdx like 'E05%' then 102
when (vn_stat.pdx between 'E03' and 'E049' or (vn_stat.pdx between 'E06' and 'E079')) then 103
when vn_stat.pdx between 'E10' and 'E149' then 104
when vn_stat.pdx between 'E40' and 'E469' then 105
when vn_stat.pdx like 'E50%' then 106
when vn_stat.pdx between 'E51' and 'E569' then 107
when vn_stat.pdx like 'E64%' then 108
when vn_stat.pdx like 'E66%' then 109
when vn_stat.pdx like 'E86%' then 110
when (vn_stat.pdx like 'E65%' or (vn_stat.pdx between 'E15' and 'E169') 
or (vn_stat.pdx between 'E20' and 'E329')or (vn_stat.pdx between 'E34' and 'E359')
or (vn_stat.pdx between 'E58' and 'E619') or (vn_stat.pdx like 'E63%') or (vn_stat.pdx like 'E65%')
or (vn_stat.pdx between 'E67' and 'E689') or (vn_stat.pdx between 'E70' and 'E809')
or (vn_stat.pdx between 'E83' and 'E859') or (vn_stat.pdx between 'E87' and 'E909')) then 111
when vn_stat.pdx between 'F00' and 'F039' then 112
when vn_stat.pdx like 'F10%' then 113
when vn_stat.pdx between 'F11' and 'F199' then 114
when ((vn_stat.pdx between 'F20' and 'F259') or (vn_stat.pdx between 'F28' and 'F299')) then 115
when ((vn_stat.pdx between 'F30' and 'F349') or (vn_stat.pdx between 'F38' and 'F399'))  then 116
when ((vn_stat.pdx between 'F40' and 'F459') or vn_stat.pdx like 'F48%')  then 117
when ((vn_stat.pdx between 'F70' and 'F739') or (vn_stat.pdx between 'F78' and 'F799')) then 118
when ((vn_stat.pdx between 'F04' and 'F079') or (vn_stat.pdx like 'F09%') or (vn_stat.pdx between 'F50' and 'F559')
or (vn_stat.pdx between 'F59' and 'F669') or (vn_stat.pdx between 'F68' and 'F699') 
or (vn_stat.pdx between 'F80' and 'F849') or (vn_stat.pdx between 'F88' and 'F959')
or (vn_stat.pdx between 'F98' and 'F999')) then 119
when vn_stat.pdx between 'G00' and 'G099' then 120
when vn_stat.pdx like 'G20%' then 121
when vn_stat.pdx like 'G30%' then 122
when vn_stat.pdx like 'G35%' then 123
when vn_stat.pdx between 'G40' and 'G419' then 124
when vn_stat.pdx between 'G43' and 'G449' then 125
when vn_stat.pdx like 'G45%' then 126
when vn_stat.pdx between 'G50' and 'G599' then 127
when vn_stat.pdx between 'G80' and 'G839' then 128
when (vn_stat.pdx between 'G10' and 'G139' or (vn_stat.pdx between 'G21' and 'G269')
or (vn_stat.pdx between 'G31' and 'G329') or (vn_stat.pdx between 'G36' and 'G379')
or (vn_stat.pdx between 'G40' and 'G479') or (vn_stat.pdx between 'G60' and 'G739')
or (vn_stat.pdx between 'G10' and 'G139') or (vn_stat.pdx between 'G21' and 'G269')
or (vn_stat.pdx between 'G31' and 'G329') or (vn_stat.pdx between 'G36' and 'G379')
or (vn_stat.pdx between 'G46' and 'G479') or (vn_stat.pdx between 'G60' and 'G649')
or (vn_stat.pdx between 'G70' and 'G739') or (vn_stat.pdx between 'G90' and 'G999')) then 129
when vn_stat.pdx between 'H00' and 'H019' then 130
when ((vn_stat.pdx between 'H10' and 'H119') or vn_stat.pdx like 'H13%')  then 131
when vn_stat.pdx between 'H15' and 'H199' then 132
when vn_stat.pdx between 'H25' and 'H289' then 133
when vn_stat.pdx like 'H33%' then 134
when (vn_stat.pdx like 'H40%' or (vn_stat.pdx like 'H42%')) then 135
when vn_stat.pdx between 'H49' and 'H509' then 136
when vn_stat.pdx like 'H52%' then 137
when vn_stat.pdx like 'H54%' then 138
when (vn_stat.pdx like 'H51%' or(vn_stat.pdx like 'H53%')or(vn_stat.pdx like 'H55%') 
or (vn_stat.pdx between 'H02' and 'H069') or (vn_stat.pdx between 'H30' and 'H329')
or (vn_stat.pdx between 'H34' and 'H369')or (vn_stat.pdx between 'H43' and 'H489') 
or (vn_stat.pdx between 'H57' and 'H599')
or (vn_stat.pdx between 'H20' and 'H229')) then 139
when vn_stat.pdx between 'H65' and 'H759' then 140
when vn_stat.pdx between 'H90' and 'H919' then 141
when (vn_stat.pdx between 'H60' and 'H629' or (vn_stat.pdx between 'H80' and 'H839')
or (vn_stat.pdx between 'H92' and 'H959')) then 142
when vn_stat.pdx between 'I00' and 'I029' then 143
when vn_stat.pdx between 'I05' and 'I099' then 144
when vn_stat.pdx like 'I10%' then 145
when ((vn_stat.pdx between 'I11' and 'I139') or vn_stat.pdx like 'I15%')  then 146
when vn_stat.pdx between 'I21' and 'I229' then 147
when (vn_stat.pdx like 'I20%' or (vn_stat.pdx between 'I23' and 'I259')) then 148
when vn_stat.pdx like 'I26%' then 149
when vn_stat.pdx between 'I44' and 'I499' then 150
when vn_stat.pdx like 'I50%' then 151
when (vn_stat.pdx between 'I27' and 'I289' or (vn_stat.pdx between 'I30' and 'I439')
or (vn_stat.pdx between 'I51' and 'I529')) then 152
when vn_stat.pdx between 'I60' and 'I629' then 153
when vn_stat.pdx like 'I63%' then 154
when vn_stat.pdx like 'I64%' then 155
when vn_stat.pdx between 'I65' and 'I699' then 156
when vn_stat.pdx like 'I70%' then 157
when vn_stat.pdx like 'I73%' then 158
when vn_stat.pdx like 'I74%' then 159
when (vn_stat.pdx between 'I71' and 'I729' or (vn_stat.pdx between 'I77' and 'I799')) then 160
when vn_stat.pdx between 'I80' and 'I829' then 161
when vn_stat.pdx like 'I83%' then 162
when vn_stat.pdx like 'I84%' then 163
when ((vn_stat.pdx between 'I85' and 'I899') or (vn_stat.pdx between 'I97' and 'I999') or vn_stat.pdx like 'I95%') then 164
when vn_stat.pdx between 'J02' and 'J039' then 165
when vn_stat.pdx like 'J04%' then 166
when (vn_stat.pdx between 'J00' and 'J019' or (vn_stat.pdx between 'J05' and 'J069')) then 167
when vn_stat.pdx between 'J10' and 'J119' then 168
when vn_stat.pdx between 'J120' and 'J189' then 169
when vn_stat.pdx between 'J20' and 'J219' then 170
when vn_stat.pdx like 'J32%' then 171
when (vn_stat.pdx between 'J30' and 'J319' or (vn_stat.pdx between 'J33' and 'J349')) then 172
when vn_stat.pdx like 'J35%' then 173
when vn_stat.pdx between 'J36' and 'J399' then 174
when vn_stat.pdx between 'J40' and 'J449' then 175
when vn_stat.pdx between 'J45' and 'J469' then 176
when vn_stat.pdx like 'J47%' then 177
when vn_stat.pdx between 'J60' and 'J659' then 178
when (vn_stat.pdx like 'J22%' or (vn_stat.pdx between 'J66' and 'J709')
or (vn_stat.pdx between 'J80' and 'J829') or (vn_stat.pdx between 'J84' and 'J869')
or (vn_stat.pdx between 'J90' and 'J969') or (vn_stat.pdx between 'J98' and 'J999')) then 179
when vn_stat.pdx like 'K02%' then 180
when (vn_stat.pdx between 'K00' and 'K019' or (vn_stat.pdx between 'K03' and 'K089')) then 181
when vn_stat.pdx between 'K09' and 'K149' then 182
when vn_stat.pdx between 'K25' and 'K279' then 183
when vn_stat.pdx like 'K29%' then 184
when (vn_stat.pdx like 'K28%' or (vn_stat.pdx between 'K20' and 'K239') 
or (vn_stat.pdx between 'K30' and 'K319')) then 185
when vn_stat.pdx between 'K35' and 'K389' then 186
when vn_stat.pdx like 'K40%' then 187
when vn_stat.pdx between 'K41' and 'K469' then 188
when vn_stat.pdx between 'K50' and 'K519' then 189
when vn_stat.pdx like 'K56%' then 190
when vn_stat.pdx like 'K57%' then 191
when ((vn_stat.pdx like 'K52%') or(vn_stat.pdx like 'K55%') or (vn_stat.pdx between 'K58' and 'K639')
or (vn_stat.pdx between 'K65' and 'K679'))  then 192
when vn_stat.pdx like 'K70%' then 193
when vn_stat.pdx between 'K71' and 'K779' then 194
when vn_stat.pdx between 'K80' and 'K819' then 195
when vn_stat.pdx between 'K85' and 'K869' then 196
when (vn_stat.pdx between 'K82' and 'K839' or (vn_stat.pdx between 'K90' and 'K939') or vn_stat.pdx like 'K87%')  then 197
when ((vn_stat.pdx between 'L00' and 'L059') or vn_stat.pdx like 'L08%')  then 198
when ((vn_stat.pdx between 'L10' and 'L149') or (vn_stat.pdx between 'L20' and 'L309')
or (vn_stat.pdx between 'L40' and 'L459') or (vn_stat.pdx between 'L50' and 'L609')
or (vn_stat.pdx between 'L62' and 'L689') or (vn_stat.pdx between 'L70' and 'L759')
or (vn_stat.pdx between 'L80' and 'L959') or (vn_stat.pdx between 'L97' and 'L999'))  then 199
when vn_stat.pdx between 'M05' and 'M149' then 200
when vn_stat.pdx between 'M15' and 'M199' then 201
when vn_stat.pdx between 'M20' and 'M219' then 202
when (vn_stat.pdx between 'M00' and 'M039' or (vn_stat.pdx between 'M22' and 'M259'))  then 203
when vn_stat.pdx between 'M30' and 'M369' then 204
when vn_stat.pdx between 'M50' and 'M519' then 205
when (vn_stat.pdx between 'M40' and 'M499' or (vn_stat.pdx between 'M53' and 'M549'))  then 206
when vn_stat.pdx between 'M60' and 'M799' then 207
when vn_stat.pdx between 'M80' and 'M859' then 208
when vn_stat.pdx like 'M86%' then 209
when vn_stat.pdx between 'M87' and 'M999' then 210
when vn_stat.pdx between 'N00' and 'N019' then 211
when vn_stat.pdx between 'N02' and 'N089' then 212
when vn_stat.pdx between 'N10' and 'N169' then 213
when vn_stat.pdx between 'N17' and 'N199' then 214
when vn_stat.pdx between 'N20' and 'N239' then 215
when vn_stat.pdx like 'N30%' then 216
when (vn_stat.pdx between 'N25' and 'N299' or (vn_stat.pdx between 'N31' and 'N399'))  then 217
when vn_stat.pdx like 'N40%' then 218
when vn_stat.pdx between 'N41' and 'N429' then 219
when vn_stat.pdx like 'N43%' then 220
when vn_stat.pdx like 'N47%' then 221
when (vn_stat.pdx between 'N44' and 'N469' or (vn_stat.pdx between 'N48' and 'N519'))  then 222
when vn_stat.pdx between 'N60' and 'N649' then 223
when vn_stat.pdx like 'N70%' then 224
when vn_stat.pdx like 'N72%' then 225
when (vn_stat.pdx like 'N71%' or (vn_stat.pdx between 'N73' and 'N779')) then 226
when vn_stat.pdx like 'N80%' then 227
when vn_stat.pdx like 'N81%' then 228
when vn_stat.pdx like 'N83%' then 229
when vn_stat.pdx between 'N91' and 'N929' then 230
when vn_stat.pdx like 'N95%' then 231
when vn_stat.pdx like 'N97%' then 232
when (vn_stat.pdx like 'N82%' or (vn_stat.pdx like 'N96%') 
or (vn_stat.pdx between 'N84' and 'N909') or (vn_stat.pdx between 'N93' and 'N949') 
or (vn_stat.pdx between 'N98' and 'N999')) then 233
when vn_stat.pdx like 'O03%' then 234
when vn_stat.pdx like 'O04%' then 235
when (vn_stat.pdx between 'O00' and 'O029' or (vn_stat.pdx between 'O05' and 'O089'))  then 236
when vn_stat.pdx between 'O10' and 'O169' then 237
when vn_stat.pdx between 'O44' and 'O469' then 238
when (vn_stat.pdx between 'O30' and 'O369' or (vn_stat.pdx between 'O40' and 'O439')
or (vn_stat.pdx between 'O47' and 'O489'))  then 239
when vn_stat.pdx between 'O64' and 'O669' then 240
when vn_stat.pdx like 'O72%' then 241
when (vn_stat.pdx between 'O20' and 'O299' or (vn_stat.pdx between 'O60' and 'O639')
or (vn_stat.pdx between 'O67' and 'O719') or (vn_stat.pdx between 'O73' and 'O759')
or (vn_stat.pdx between 'O81' and 'O849'))  then 242
when vn_stat.pdx like 'O80%' then 243
when vn_stat.pdx between 'O85' and 'O999' then 244
when vn_stat.pdx between 'P00' and 'P049' then 245
when vn_stat.pdx between 'P05' and 'P079' then 246
when vn_stat.pdx between 'P10' and 'P159' then 247
when vn_stat.pdx between 'P20' and 'P219' then 248
when vn_stat.pdx between 'P22' and 'P289' then 249
when vn_stat.pdx between 'P35' and 'P379' then 250
when vn_stat.pdx between 'P38' and 'P399' then 251
when vn_stat.pdx like 'P55%' then 252
when (vn_stat.pdx like 'P08%' or (vn_stat.pdx like 'P29%') or (vn_stat.pdx like 'P83%') 
or (vn_stat.pdx between 'P50' and 'P549')
or (vn_stat.pdx between 'P56' and 'P619')
or (vn_stat.pdx between 'P70' and 'P789')
or (vn_stat.pdx between 'P80' and 'P819')
or (vn_stat.pdx between 'P90' and 'P969'))  then 253
when vn_stat.pdx like 'Q05%' then 254
when (vn_stat.pdx between 'Q00' and 'Q049' or (vn_stat.pdx between 'Q06' and 'Q079'))  then 255
when vn_stat.pdx between 'Q20' and 'Q289' then 256
when vn_stat.pdx between 'Q35' and 'Q379' then 257
when vn_stat.pdx like 'Q41%' then 258
when (vn_stat.pdx between 'Q38' and 'Q409' or (vn_stat.pdx between 'Q42' and 'Q459'))  then 259
when vn_stat.pdx like 'Q53%' then 260
when (vn_stat.pdx between 'Q50' and 'Q529' or (vn_stat.pdx between 'Q54' and 'Q569')
or (vn_stat.pdx between 'Q60' and 'Q649'))  then 261
when vn_stat.pdx like 'Q65%' then 262
when vn_stat.pdx like 'Q66%' then 263
when vn_stat.pdx between 'Q67' and 'Q799' then 264
when (vn_stat.pdx between 'Q10' and 'Q189' or (vn_stat.pdx between 'Q30' and 'Q349')
or (vn_stat.pdx between 'Q80' and 'Q879') or vn_stat.pdx like 'Q89%' )  then 265
when ((vn_stat.pdx between 'Q90' and 'Q939') or (vn_stat.pdx between 'Q95' and 'Q999'))  then 266
when vn_stat.pdx like 'R10%' then 267
when vn_stat.pdx like 'R50%' then 268
when vn_stat.pdx like 'R54%' then 269
when (vn_stat.pdx between 'R00' and 'R079' or (vn_stat.pdx between 'R11' and 'R239')
or (vn_stat.pdx between 'R25' and 'R369') or (vn_stat.pdx between 'R39' and 'R499') 
or (vn_stat.pdx between 'R51' and 'R539') or (vn_stat.pdx between 'R55' and 'R659') 
or (vn_stat.pdx between 'R68' and 'R879') or (vn_stat.pdx between 'R89' and 'R699')
or (vn_stat.pdx between 'R98' and 'R999') or vn_stat.pdx like 'R09%' )  then 270
when vn_stat.pdx like 'S02%' then 271
when vn_stat.pdx like 'S22%' OR vn_stat.pdx like 'S32%'  OR vn_stat.pdx like 'T08%'  then 272
when vn_stat.pdx like 'S72%' then 273
when vn_stat.pdx like 'S42%' OR vn_stat.pdx like 'S52%' OR vn_stat.pdx like 'S62%'  OR vn_stat.pdx like 'S82%'  OR vn_stat.pdx like 'S92%'  OR vn_stat.pdx like 'T10%'  OR vn_stat.pdx like 'T12%' then 274
when vn_stat.pdx like 'T02%' then 275
when vn_stat.pdx like 'S03%' OR vn_stat.pdx like 'S23%'  OR vn_stat.pdx like 'S33%'  OR vn_stat.pdx like 'S43%'  OR vn_stat.pdx like 'S53%'  OR vn_stat.pdx like 'S63%'  OR vn_stat.pdx like 'S73%'  OR vn_stat.pdx like 'S83%'  OR vn_stat.pdx like 'S93%'  OR vn_stat.pdx like 'T03%'  then 276
when vn_stat.pdx like 'S05%' then 277
when vn_stat.pdx like 'S60%' then 278
when (vn_stat.pdx between 'S26' and 'S279' or (vn_stat.pdx between 'S36' and 'S379')) then 279 
when (vn_stat.pdx between 'S07' and 'S089' or (vn_stat.pdx like 'S28%') or (vn_stat.pdx like 'S38%')
or (vn_stat.pdx between 'S47' and 'S489') or (vn_stat.pdx between 'S57' and 'S589') 
or (vn_stat.pdx between 'S67' and 'S689') or (vn_stat.pdx between 'S77' and 'S789') 
or (vn_stat.pdx between 'S87' and 'S889') or (vn_stat.pdx between 'S97' and 'S989') 
or (vn_stat.pdx between 'T04' and 'T059'))  then 280
when (vn_stat.pdx like 'S04%' or (vn_stat.pdx like 'S99%') or (vn_stat.pdx like 'T09%')
or (vn_stat.pdx like 'T11%')    
or (vn_stat.pdx between 'S00' and 'S019') or (vn_stat.pdx between 'S09' and 'S219') 
or (vn_stat.pdx between 'S24' and 'S259') or (vn_stat.pdx between 'S29' and 'S319') 
or (vn_stat.pdx between 'S34' and 'S359') or (vn_stat.pdx between 'S39' and 'S419') 
or (vn_stat.pdx between 'S44' and 'S469') or (vn_stat.pdx between 'S49' and 'S519')
or (vn_stat.pdx between 'S54' and 'S569') or (vn_stat.pdx between 'S59' and 'S619') 
or (vn_stat.pdx between 'S64' and 'S669') or (vn_stat.pdx between 'S69' and 'S719') 
or (vn_stat.pdx between 'S74' and 'S769') or (vn_stat.pdx between 'S79' and 'S819') 
or (vn_stat.pdx between 'S84' and 'S869') or (vn_stat.pdx between 'S89' and 'S919') 
or (vn_stat.pdx between 'S94' and 'S969') or (vn_stat.pdx between 'T00' and 'T019')
or (vn_stat.pdx between 'T06' and 'T079') or (vn_stat.pdx between 'T13' and 'T149'))  then 281
when vn_stat.pdx between 'T15' and 'T199' then 282
when vn_stat.pdx between 'T20' and 'T329' then 283
when vn_stat.pdx between 'T36' and 'T509' then 284
when vn_stat.pdx between 'T51' and 'T659' then 285
when vn_stat.pdx like 'T74%' then 286
when (vn_stat.pdx between 'T33' and 'T359' 
or(vn_stat.pdx between 'T66' and 'T719') or (vn_stat.pdx like 'T73%') 
or(vn_stat.pdx like 'T75%') or (vn_stat.pdx like 'T78%')) then 287
when vn_stat.pdx between 'T79' and 'T889' then 288
when vn_stat.pdx between 'T90' and 'T989' then 289
/*when vn_stat.pdx between 'Z00' and 'Z049'or (vn_stat.pdx between 'Z080' and 'Z139') then 290
when vn_stat.pdx like 'Z21%' then 291
when (vn_stat.pdx like 'Z20%' or (vn_stat.pdx between 'Z220' and 'Z299')) then 292
when vn_stat.pdx like 'Z30%' then 293
when vn_stat.pdx between 'Z340' and 'Z369' then 294
when vn_stat.pdx like 'Z38%' then 295
when vn_stat.pdx like 'Z37%' or (vn_stat.pdx between 'Z390' and 'Z399') then 296
when vn_stat.pdx between 'Z400' and 'Z549' then 297
when ((vn_stat.pdx between 'Z310' and 'Z339')or (vn_stat.pdx between 'Z550' and 'Z659')
or(vn_stat.pdx between 'Z700' and 'Z769') or (vn_stat.pdx between 'Z800' and 'Z999')) then 298
when vn_stat.pdx like 'U071' then 299*/
else 0 END AS dx
    FROM ovst
    LEFT JOIN vn_stat ON ovst.vn = vn_stat.vn
    LEFT JOIN patient ON ovst.hn = patient.hn
    WHERE ovst.vstdate >= CAST(:start_date AS date)
      AND ovst.vstdate < (CAST(:end_date AS date) + INTERVAL '1 day')
      AND ovst.an IS NULL
),
summary AS (
    SELECT
        dx,
        COUNT(DISTINCT vn) AS visit_count,
        COUNT(DISTINCT hn) AS person_count
    FROM base
    WHERE dx <> 0
    GROUP BY dx
)
SELECT
    g.dx AS disease_group_no,
    case when g.dx = 1 then 'โรคบิดมีตัว (Amoebiasis)'
when g.dx = 2 then 'โรคลําไส้อักเสบอื่นๆ(Other intestinal infectious disease)'
when g.dx = 3 then 'โรคบิดจากเชื้อซิเกลลา(Shigellosis)'
when g.dx = 4 then 'โรคบิดมีตัว(Amoebiasis)'
when g.dx = 5 then 'อาการท้องร่วงกระเพาะและลําไส้อักเสบซึ่งสันนิษฐานว่าเกิดจากการติดเชื้อ(Diarrhoea and gastroenteritis of presumed infectious origin)'
when g.dx = 6 then 'โรคลําไส้อักเสบอื่นๆ(Other intestinal infectious diseases)'
when g.dx = 7 then 'วัณโรคทางเดินหายใจ(Respiratory tuberculosis)'
when g.dx = 8 then 'วัณโรคอื่นๆ(Other tuberculosis)'
when g.dx = 9 then 'กาฬโรค(Plague)'
when g.dx = 10 then 'โรคติดเชื้อบูรเซลลา(Brucellosis)'
when g.dx = 11 then 'โรคเรื้อน(Leprosy)'
when g.dx = 12 then 'บาดทะยักในเด็กแรกเกิด(Tetanus neonatorum)'
when g.dx = 13 then 'บาดทะยักอื่นๆ(Other tetanus)'
when g.dx = 14 then 'โรคคอตีบ(Diphtheria)'
when g.dx = 15 then 'โรคไอกรน(Whooping cough)'
when g.dx = 16 then 'การติดเชื้อเมนิงโกคอคคัส(Meningococcal infection)'
when g.dx = 17 then 'โลหิตเป็นพิษ(Septicaemia)'
when g.dx = 18 then 'โรคจากแบคทีเรียอื่นๆ(Other bacterial diseases)'
when g.dx = 19 then 'ซิฟิลิสแต่กําเนิด(Congenital syphilis)'
when g.dx = 20 then 'ซิฟิลิสระยะเริ่ม(Early syphilis)'
when g.dx = 21 then 'ซิฟิลิสอื่นๆ(Other syphilis)'
when g.dx = 22 then 'การติดเชื้อหนองใน(Gonococcal infection)'
when g.dx = 23 then 'โรคติดต่อทางเพศสัมพันธืจากเชื้อคลามัยเดีย(Sexually transmitted chlamydial diseases)'
when g.dx = 24 then 'โรคติดเชื้ออื่นๆที่ติดต่อทางเพศสัมพันธ์เป๊นส่วนมาก(Other infections with a predominantly sexual mode of transmission)'
when g.dx = 25 then 'โรคไข้กลับซ้ำ(Relapsing fevers)'
when g.dx = 26 then 'ริดสีดวงตา(Trachoma)'
when g.dx = 27 then 'ไข้รากสาดใหญ่(Typhus fever)'
when g.dx = 28 then 'โรคโปลิโอเฉียบพลัน(Acute poliomyelitis)'
when g.dx = 29 then 'โรคพิษสุนัขบ้า(Rabies)'
when g.dx = 30 then 'สมองอักเสบจากเชื้อไวรัส(Viral encephalitis)'
when g.dx = 31 then 'ไข้เหลือง(Yellow fever)'
when g.dx = 32 then 'ไข้จากไวรัสที่นําโดยแมลงและไข้เลือดออกที่เกิดจากไวรัสอื่นๆ(Other arthropod-borne viral fevers and viral haemorrhagic fevers)'
when g.dx = 33 then 'เริม(Herpesviral infections)'
when g.dx = 34 then 'อีสุกอีใสและงูสวัส(Varicella and zoster)'
when g.dx = 35 then 'หัด(Measles)'
when g.dx = 36 then 'หัดเยอรมัน(Rubella)'
when g.dx = 37 then 'ตับอักเสบเฉียบพลันชนิดบี(Acute hepatitis B)'
when g.dx = 38 then 'ตับอักเสบจากไวรัสอื่นๆ(Other viral hepatitis)'
when g.dx = 39 then 'ภูมิคุ้มกันบกพร่องเนื่องจากไวรัส(HIV)(Human immunodeficiency virus [HIV] disease)'
when g.dx = 40 then 'คางทูม(Mumps)'
when g.dx = 41 then 'โรคจากไวรัสอื่น(Other viral diseases)'
when g.dx = 42 then 'โรคติดเชื้อรา(Mycoses)'
when g.dx = 43 then 'มาลาเรีย(Malaria)'
when g.dx = 44 then 'โรคลิซมาเนีย(Leishmaniasis)'
when g.dx = 45 then 'โรคทริปาโนโซม(Trypanosomiasis)'
when g.dx = 46 then 'โรคติดเชื้อซิสโตโซม(Schistosomiasis )'
when g.dx = 47 then 'โรคพยาธิใบไม้อื่นๆ(Other fluke infections)'
when g.dx = 48 then 'โรคพยาธิเอคคิโนคอคคัส(Echinococcosis)'
when g.dx = 49 then 'โรคพยาธิดราคันคูลัส(Dracunculiasis)'
when g.dx = 50 then 'โรคพยาธิออนโคเซอร์คา(Onchocerciasis)' 
when g.dx = 51 then 'โรคพยาธิฟิลาเรีย(Filariasis)'
when g.dx = 52 then 'โรคพยาธิปากขอ(Hookworm diseases)'
when g.dx = 53 then 'โรคพยาธิตัวตืดอื่นๆ(Other helminthiases)'
when g.dx = 54 then 'ผลตามหลังวัณโรค(Sequelae of tuberculosis)'
when g.dx = 55 then 'ผลตามหลังโรคโปลิโอ(Sequelae of poliomyelitis)'
when g.dx = 56 then 'ผลตามหลังโรคเรื้อน(Sequelae of leprosy)'
when g.dx = 57 then 'โรคติดเชื้อและปรสิตอื่นๆ(Other infectious and parasitic diseases)'
when g.dx = 58 then 'เนื้องอกร้ายของริมฝีปาก ช่องปากและคอหอย(Malignant neoplasm of lip, oral cavity and pharynx)'
when g.dx = 59 then 'เนื้องอกร้ายที่กระเพาะอาหาร(Malignant neoplasm of oesophagus)'
when g.dx = 60 then 'เนื้องอกร้ายที่กระเพาะอาหาร(Malignant neoplasm of stomach)'
when g.dx = 61 then 'เนื้องอกร้ายของลําไส้ใหญ่(Malignant neoplasm of colon)'
when g.dx = 62 then 'โรคติดเชื้อและปรสิตอื่นๆ(Other infectious and parasitic diseases)'
when g.dx = 63 then 'เนื้องอกร้ายที่รอยต่อลําไส้ใหญ่เร็คดัมและซิกมอยด์ เร็คดัม ทวารหนักและช่องทวารหนัก(Other infectious and parasitic diseases anal canal)'
when g.dx = 64 then 'เนื้องอกร้ายที่ตับและท่อน้ำดีในตับ(Malignant neoplasm of liver and intrahepatic bile ducts)'
when g.dx = 65 then 'เนื้องอกร้ายที่อวัยวะย่อยอาหารอื่นๆ(Other malignant neoplasms of digestive organs )'
when g.dx = 66 then 'เนื้องอกร้ายที่กล่องเสียง(Malignant neoplasms of larynx)'
when g.dx = 67 then 'เนื้องอกร้ายที่หลอดคอ หลอดลม และปอด(Malignant neoplasm of trachea, bronchus and lung)'
when g.dx = 68 then 'เนื้องอกร้ายที่อวัยวะหายใจและอวัยวะที่ช่องอก(Other malignant neoplasms of respiratory and intrathoracic organs )'
when g.dx = 69 then 'เนื้องอกร้ายที่กระดูกและกระดูกอ่อนผิวข้อ(Malignant neoplasm of bone and articular cartilage)'
when g.dx = 70 then 'เนื้องอกร้ายที่เมลาโนมาของผิวหนัง(Malignant melanoma of skin)'
when g.dx = 71 then 'เนื้องอกร้ายที่ผิวหนังอื่นๆ(Other malignant neoplasms of skin)'
when g.dx = 72 then 'เนื้องอกร้ายที่เมโสชีเรียลและเนื้อเยื่ออ่อน(Malignant neoplasms of mesothelial and soft tissue)'
when g.dx = 73 then 'เนื้องอกร้ายที่เต้านม(Malignant neoplasm of breast)'
when g.dx = 74 then 'เนื้องอกร้ายที่ปากมดลูก(Malignant neoplasm of cervix uteri)'
when g.dx = 75 then 'เนื้องอกร้ายอื่นๆที่มิได้ระบุส่วนของมดลูก(Malignant neoplasm of other and unspecified parts of uterus)'
when g.dx = 76 then 'เนื้องอกร?ายของอวัยวะสืบพันธุ์หญิง(Other malignant neoplasms of female genital organs )'
when g.dx = 77 then 'เนื้องอกร้ายที่ต่อมลูกหมาก(Malignant neoplasm of prostate)'
when g.dx = 78 then 'เนื้องอกร้ายของอวัยวะสืบพันธุ์ชาย(Other malignant neoplasms of male genital organs)'
when g.dx = 79 then 'เนื้องอกร้ายที่กระเพาะปัสสาวะ(Malignant neoplasm of bladder)'
when g.dx = 80 then 'เนื้องอกร้ายอื่นๆที่ท่อป้สสาวะ(Other malignant neoplasm of urinary tract)'
when g.dx = 81 then 'เนื้องอกร้ายของตาและส่วนประกอบ(Malignant neoplasm of eye and adnexa)'
when g.dx = 82 then 'เนื้องอกร้ายของสมอง(Malignant neoplasm of brain)'
when g.dx = 83 then 'เนื้องอกร้ายที่ส่วนอื่นๆของระบบประสาทส่วนกลาง(Malignant neoplasm of other parts of central nervous system)'
when g.dx = 84 then 'เนื้องอกอื่นๆและที่ไม่ทราบสาเหตุ เนื้องอกทุติยภูมิที่มิได้ระบุรายละเอียดและเกิดขึ้นหลายแห่ง(Malignant neoplasm of other, ill-defined, secondary, unspecified and multiple sites)'
when g.dx = 85 then 'โรคฮอดกินส์(Hodgkin is disease )'
when g.dx = 86 then 'เนื้องอกร้ายลิมโฟมาที่มิใช่โรคฮอดกินส์(Non-Hodgkin is lymphoma)'
when g.dx = 87 then 'ลิวคีเมีย(Leukaemia)'
when g.dx = 88 then 'เนื้องอกร้ายอื่นๆของลิมฟอยด์อื่นๆระบบสร้างเม็ดเลือดและเนื้อเยื่อ(Other malignant neoplasms of lymphoid, haematopoietic and related tissue )'
when g.dx = 89 then 'มะเร็งจํากัดเฉพาะที่ของปากมดลูก(Carcinoma in situ of cervix uteri)'
when g.dx = 90 then 'เนื้องอกไม่ร้ายของผิวหนัง(Benign neoplasm of skin)'
when g.dx = 91 then 'เนื้องอกไม่ร้ายของเต้านม(Benign neoplasm of breast)'
when g.dx = 92 then 'ไลโอไมโอมาที่ มดลูก(Leiomyoma of uterus)'
when g.dx = 93 then 'เนื้องอกไม่ร้ายที่รังไข่(Benign neoplasm of ovary)'
when g.dx = 94 then 'เนื้อองอกไม่ร้ายที่ระบบปัสสาวะ(Benign neoplasm of urinary organs)'
when g.dx = 95 then 'เนื้องอกไม่ร้ายของสมองและส่วนอื่นของระบบประสาทส่วนกลาง(Benign neoplasm of brain and other parts of central nervous system)'
when g.dx = 96 then 'เนื้องอกไม่ร้ายจํากัดเฉพาะที่อื่นๆและเนื้องอกบางชนิดที่ไม่ทราบพฤติกรรม(Other in situ and benign neoplasms and neoplasms of uncertain and unknown behaviour )'
when g.dx = 97 then 'โลหิตจางจากการขาดธาตุเหล็ก(Iron deficiency anaemia)'
when g.dx = 98 then 'โลหิตจางอื่นๆ(Other anaemias)'
when g.dx = 99 then 'ภาวะเลือดออกอื่นๆโรคเลือดและอวัยวะที่สร?างเลือด(Haemorrhagic conditions and other diseases of blood and blood forming organs )'
when g.dx = 100 then 'ความผิดปกติที่เกี่ยวกับกลไกของภูมิคุ้มกัน(Certain disorders involving the immune mechanism)'
when g.dx = 101 then 'การขาดไอโอดีนที่มีความสัมพันธ์กับต่อมธัยรอยด(Iodine-deficiency-related thyroid disorders)'
when g.dx = 102 then 'โรคพิษธัยรอยด์(Thyrotoxicosis)'
when g.dx = 103 then 'ความผิดปกติของต่อมธัยรอยด์อื่นๆ(Other disorders of thyroid)'
when g.dx = 104 then 'เบาหวาน(Diabetes mellitus)'
when g.dx = 105 then 'ทุพโภชนาการ 1(Malnutrition)'
when g.dx = 106 then 'การขาดวิตามินเอ(Vitamin A deficiency)'
when g.dx = 107 then 'การขาดวิตามินอื่นๆ(Other vitamin deficiencies)'
when g.dx = 108 then 'ผลที่ตามมาของภาวะทุพโภชนาการและภาวะพร้องโภชนาการอื่นๆ(Sequelae of malnutrition and other nutritional deficiencies)'
when g.dx = 109 then 'โรคอ้วน(Obesity)'
when g.dx = 110 then 'ความผิดปกติของต่อมธัยรอยด์อื่นๆ(Volume depletion)'
when g.dx = 111 then 'ความผิดปกติของต่อมไร้ท่อ โภชนาการและเมตะบอลิกอื่นๆ(Other endocrine, nutritional and metabolic disorders )'
when g.dx = 112 then 'สมองเสื่อม(Dementia)'
when g.dx = 113 then 'ความผิดปกติของพฤติกรรมและจิตประสาทที่เกิดจากการเสพอัลกอฮอล(Mental and behavioural disorders due to use of alcohol)'
when g.dx = 114 then 'ความผิดปกติทางพฤติกรรมและจิตประสาทที่เกิดดจากการใช้วัตถุออกฤทธิต่อจิตประสาทอื่นๆ(Mental and behavioural disorders due to other psychoactive substance use)'
when g.dx = 115 then 'จิตเภท พฤติกรรมแบบจิตเภทและความหลงผิด(Schizophrenia, schizotypal, and delusional disorders)'
when g.dx = 116 then 'ความผิดปกติทางอารมณ์(Mood [affective] disorders)'
when g.dx = 117 then 'โรคประสาท อาการทางกายที่เกิดจากจิตใจและความเครียด(Neurotic, stress-related, and somatoform disorders)'
when g.dx = 118 then 'ภาวะปัญญาอ่อน(Mental retardation)'
when g.dx = 119 then 'ความผิดปกติทางจิตและพฤติกรรมอื่นๆ(Other mental and behavioural disorders)'
when g.dx = 120 then 'การอักเสบของระบบประสาทส่วนกลาง(Inflammatory diseases of the central nervous system)'
when g.dx = 121 then 'โรคพาคินซัน(Parkinson s disease)'
when g.dx = 122 then 'โรคแอลไซเมอร์(Alzheimer s disease )'
when g.dx = 123 then 'มัลติเปิล สเคลอโรสิส(Multiple sclerosis)'
when g.dx = 124 then 'ลมบ้าหมู(Epilepsy)'
when g.dx = 125 then 'โรคไมเกรนและกลุ่มอาการปวดศีรษะอื่นๆ(Migraine and other headache syndromes)'
when g.dx = 126 then 'โรคเลือดไปเลี้ยงสมองน้อยชั่วคราวและกลุ่มอาการต่อเนื่อง(Transient cerebral ischaemic attacks and related syndromes)'
when g.dx = 127 then 'ความผิดปกติของเส้นประสาท รากประสาทและปมประสาท(Nerve, nerve root and plexus disorders)'
when g.dx = 128 then 'สมองพิการและกลุ่มอาการอัมพาตอื่นๆ(Cerebral palsy and other paralytic syndromes)'
when g.dx = 129 then 'โรคของระบบประสาทอื่นๆ(Other diseases of the nervous system)'
when g.dx = 130 then 'การอักเสบของหนังตา(Inflammation of eyelid)'
when g.dx = 131 then 'เยื่อบุตาอ้กเสบและความผิดปกติของเยื่อบุตาอื่นๆ(Conjunctivitis and other disorders of conjunctiva)'
when g.dx = 132 then 'กระจกตาอักเสบและความผิดปกติของตาขาวและกระจกตาอื่นๆ(Keratitis and other disorders of sclera and cornea)'
when g.dx = 133 then 'ต้อกระจกและความผิดปกติของเลนส์สีอื่นๆ(Cataract and other disorders of lens)'
when g.dx = 134 then 'จอประสาทตาหลุดออกและรอยฉีกของจอประสาทตา(Retinal detachments and breaks)'
when g.dx = 135 then 'ต้อหิน(Glaucoma)'
when g.dx = 136 then 'ตาเหล่(Strabismus)'
when g.dx = 137 then 'ความผิดปกติของสายตาและการเพ่งมอง(Disorders of refraction and accommodation)'
when g.dx = 138 then 'ตาบอดและสายตาเลือนลาง(Blindness and low vision)'
when g.dx = 139 then 'โรคของตาและส่วนประกอบของตาอื่นๆ(Other diseases of the eye and adnexa)'
when g.dx = 140 then 'หูชั้นกลางอักเสบและความผิดปกติของหูชั้นกลางและปุ่มกกหูอื่นๆ(Otitis media and other disorders of middle ear and mastoid)'
when g.dx = 141 then 'การสูญเสียการได้ยิน(Hearing loss)'
when g.dx = 142 then 'โรคของหูและปุ่มกกหูอื่นๆ(Other diseases of the ear and mastoid process)'
when g.dx = 143 then 'ไข้รูมาติกเฉียบพลัน(Acute rheumatic fever)'
when g.dx = 144 then 'โรคหัวใจรูมาติกเรื้อรัง(Chronic rheumatic heart disease)'
when g.dx = 145 then 'ความดันโลหิตสูงที่ไม่มีสาเหตุนํา(Essential (primary) hypertension)'
when g.dx = 146 then 'โรคความดันโลหิตสูงอื่นๆ(Other hypertensive diseases)'
when g.dx = 147 then 'กล้ามเนื้อหัวใจตายเฉียบพลัน(Acute myocardial infarction)'
when g.dx = 148 then 'โรคหัวใจขาดเลือดอื่นๆ(Other ischaemic heart diseases)'
when g.dx = 149 then 'ก้อนเลือดอุดตนในหลอดเลือดใหญ่ของปอด(Other ischaemic heart diseases)'
when g.dx = 150 then 'ความผิดปกติของการนํากระแสไฟฟ้าหัวใจและหัวใจเต้นผิดจังหวะ(Conduction disorders and cardiac arrhythmias )'
when g.dx = 151 then 'หัวใจล้มเหลว(Heart failure)'
when g.dx = 152 then 'โรคหัวใจอื่นๆ(Other heart diseases)'
when g.dx = 153 then 'เลือดออกในสมอง(Intracranial haemorrhage)'
when g.dx = 154 then 'เนื้อสมองตาย(Cerebral infarction)'
when g.dx = 155 then 'เป็นลมหมดสติที่ไม่จัดกลุ่มว่าเป็นจากเลือดออกในสมองหรือเนื้อสมองตายจากการขาดเลือด(Stroke, not specified as haemorrhage or infarction)'
when g.dx = 156 then 'โรคหลอดเลือดในสมองอื่นๆ(Other cerebrovascular diseases)'
when g.dx = 157 then 'อะเธอโรสเคลอโรสิส(Atherosclerosis)'
when g.dx = 158 then 'โรคหลอดเลือดส่วนปลายอื่นๆ(Other peripheral vascular diseases)'
when g.dx = 159 then 'ลิ่มเลือดและก้อนเลือดอุดตันทหลอดเลือดแดง(Arterial embolism and thrombosis)'
when g.dx = 160 then 'โรคของหลอดเลือดแดงหลอดเลือดแดงย่อยและแคปิลารีอื่นๆ(Other diseases of arteries, arterioles and capillaries)'
when g.dx = 161 then 'หลอดเลือดดําอักเสบ หลอดเลือดดําอักเสบมีลิ่มเลือดก้อนเลือดและลิ่มเลือดในหลอดเลือดดํา(Phlebitis, thrombophlebitis, venous embolism and thrombosis)'
when g.dx = 162 then 'หลอดเลือดดําขอดของระยางส่วนล่าง(Varicose veins of lower extremities)'
when g.dx = 163 then 'ริดสีดวงทวาร(Haemorrhoids)'
when g.dx = 164 then 'โรคอื่น ๆของระบบไหลเวียนโลหิต(Other diseases of the circulatory system)'
when g.dx = 165 then 'คออักเสบเฉียบพลันและต่อมทอนซิลอักเสบเฉียบพลัน(Acute pharyngitis and acute tonsillitis)'
when g.dx = 166 then 'กล่องเสียงและหลอดลมใหญ่อักเสบเฉียบพลัน(Acute laryngitis and tracheitis)'
when g.dx = 167 then 'การติดเชื้อของทางเดินหายใจส่วนบนแบบเฉียบพลันอื่นๆ(Other acute upper respiratory infections)'
when g.dx = 168 then 'ไข้หวัดใหญ่(Influenza)'
when g.dx = 169 then 'ปอดบวม(Pneumonia)'
when g.dx = 170 then 'หลอดลมอักเสบเฉียบพลันและหลอดลมเล็กอักเสบเฉียบพลัน(Acute bronchitis and acute bronchiolitis)'
when g.dx = 171 then 'ไซนัสอักเสบเรื้อรัง(Chronic sinusitis)'
when g.dx = 172 then 'โรคอื่นของจมูกและไซนัส(Other diseases of nose and nasal sinuses)'
when g.dx = 173 then 'โรคเรื้อรังของต่อมทอนซิลและต่อมน้ำเหลืองในคอ(Chronic disease of tonsils and adenoids)'
when g.dx = 174 then 'โรคอื่นๆของระบบหายใจส่วนบน(Other diseases of upper respiratory tract)'
when g.dx = 175 then 'โรคหลอดลมอักเสบ ถุงลมโป่งพองและปอดชนิดอุดกั้นแบบเรื้อรังอื่น(Bronchitis, emphysema and other chronic obstructive pulmonary diseases)'
when g.dx = 176 then 'โรคหืด(Asthma)'
when g.dx = 177 then 'โรคหลอดลมเล็กโป่งพอง(Bronchiectasis)'
when g.dx = 178 then 'โรคฝุ่นสะสมในปอด(Pneumoconiosis)'
when g.dx = 179 then 'โรคอื่นๆของระบบทางเดินหายใจ(Other diseases of the respiratory system)'
when g.dx = 180 then 'ฟันผุ(Dental caries)'
when g.dx = 181 then 'ความผิดปกติอื่นๆของฟันและโครงสร้าง(Other disorders of teeth and supporting structures)'
when g.dx = 182 then 'โรคอื่นๆของช่องปาก ต่อมน้ำลายและขากรรไกร(Other diseases of the oral cavity, salivary glands and jaws)'
when g.dx = 183 then 'แผลเปลื่อยของกระเพาะอาหารดูโอเดนัม(Gastric and duodenal ulcer)'
when g.dx = 184 then 'กระเพาะอาหารอักเสบและดูโอเดนัมอักเสบ(Gastritis and duodenitis)'
when g.dx = 185 then 'โรคอื่นๆของหลอดอาหาร กระเพาะและดูโอเดนัม(Other diseases of oesophagus, stomach and duodenum )'
when g.dx = 186 then 'โรคของไส้ติ่ง(Diseases of appendix)'
when g.dx = 187 then 'โรคอื่นๆของหลอดอาหาร กระเพาะและดูโอเดนัม(Inguinal hernia)'
when g.dx = 188 then 'ไส้เลื่อนอื่นๆ(Other hernia)'
when g.dx = 189 then 'โรคโครนและลําไส้ใหญ่อักเสบแผลเปลื่อย(Crohn s disease and ulcerative colitis)'
when g.dx = 190 then 'ลําไส้ไม่ทํางานและลําไส้เกิดอุดตันแบบไม่มีไส้เลื่อน(Paralytic ileus and intestinal obstruction without hernia)'
when g.dx = 191 then 'โรคติ่งเนื้อของลําไส้(Diverticular disease of intestine)'
when g.dx = 192 then 'โรคอื่นๆของลําไส้และเยื่อบุช่องท้อง(Other diseases of intestines and peritoneum)'
when g.dx = 193 then 'โรคตับเกี่ยวกับอัลกอฮอล์(Alcoholic liver disease)'
when g.dx = 194 then 'โรคอื่นๆของตับ(Other diseases of liver)'
when g.dx = 195 then 'โรคนิ่วในระบบน้ำดีและถุงน้ำดีอักเสบ(Cholelithiasis and cholecystitis)'
when g.dx = 196 then 'ตับอ่อนอักเสบเฉียบพลันและโรคอื่นๆของตับอ่อน(Acute pancreatitis and other diseases of the pancreas)'
when g.dx = 197 then 'โรคอื่นๆของระบบย่อยอาหาร(Other diseases of the digestive system)'
when g.dx = 198 then 'โรคอักเสบติดเชื้อของผิวหนังและเนื้อเยื่อใต้ผิวหนัง(Infections of the skin and subcutaneous tissue)'
when g.dx = 199 then 'โรคอื่นๆของผิวหนังและเนื้อเยื่อใต้ผิวหนัง(Other diseases of the skin and subcutaneous)'
when g.dx = 200 then 'ข้ออักเสบรูห์มาตอยและข้ออักเสบหลายข้อ(Rheumatoid arthritis and other inflammatory polyarthropathies)'
when g.dx = 201 then 'โรคข้อเสื่อม(Arthrosis)'
when g.dx = 202 then 'ความพิการของแขนขา(Acquired deformities of limbs)'
when g.dx = 203  then 'โความผิดปกติอื่นๆของข้อ(Other disorders of joints)'
when g.dx = 204 then 'ความผิดปกติของระบบเนื้อเยื่อประสาน(Systemic connective tissue disorders)'
when g.dx = 205 then 'กระดูกสันหลังและหมอนรองกระดูกสันหลังอื่นๆผิดปกติ(Cervical and other intervertebral disc disorders)'
when g.dx = 206  then 'พยาธิสภาพของหลังส่วนอื่นๆ(Other dorsopathies)'
when g.dx = 207 then 'เนื้อเยื่อผิดปกติ(Soft tissue disorders)'
when g.dx = 208 then 'ความผิดปกติของความหนาแน่นของเนื้อกระดูกและโครงสร้าง(Disorders of bone density and structure)'
when g.dx = 209 then 'กระดูกอักเสบ(Osteomyelitis)'
when g.dx = 210 then 'โรคอื่นๆของระบบกล้ามเนื้อและเนื้อเยื่อประสาน(Other diseases of the musculoskeletal system and connective tissue)'
when g.dx = 211 then 'กลุ่มอาการไตอักเสบเฉียบพลันและชนิดกําเริบเร็ว(Acute and rapidly progressive nephritic syndromes)'
when g.dx = 212 then 'โรคอื่นๆของหลอดอาหาร กระเพาะและดูโอเดนัม(Other diseases of oesophagus, stomach and duodenum)'
when g.dx = 213 then 'โรคของท่อและเนื้อเยื่อระหว่างท่อในไต(Renal tubulo-interstitial diseases)'
when g.dx = 214 then 'ไตวาย(Renal failure)'
when g.dx = 215 then 'นิ่วในระบบทางเดินปัสสาวะ(Urolithiasis)'
when g.dx = 216 then 'กระเพาะปัสสาวะอักเสบ(Cystitis)'
when g.dx = 217 then 'โรคอื่นๆของระบบทางเดินปัสสาวะ(Other diseases of the urinary system)'
when g.dx = 218 then 'ต่อมลูกหมากโตจากการเพิ่มจำนวนเซล(Hyperplasia of prostate)'
when g.dx = 219 then 'ความผิดปกติอื่นๆของต่อมลูกหมาก(Other disorders of prostate)'
when g.dx = 220 then 'ถุงน้ำและถุงที่มีอสุจิที่อัณฑะ(Hydrocele and spermatocele)'
when g.dx = 221 then 'หนังหุ่มปลายองคชาติยาวเกินไป ปลายตีบรูเปิดไม่ได้หรือเปิดลําบาก(Redundant prepuce, phimosis and paraphimosis)'
when g.dx = 222 then 'โรคอื่นๆของอวัยวะสืบพันธุ์ชาย(Other diseases of male genital organs)'
when g.dx = 223 then 'ความผิดปกติของเต้านม(Disorders of the breast)'
when g.dx = 224 then 'ปีกมดลูกและรังไข่อักเสบ(Salpingitis and oophoritis)'
when g.dx = 225 then 'ปากมดลูกอักเสบ(Inflammatory disease of cervix uteri)'
when g.dx = 226 then 'การอักเสบอื่นๆของอวัยวะในอุ้งเชิงกรานสตรี(Other inflammatory diseases of female pelvic organs)'
when g.dx = 227 then 'เยื่อบุมดลูกอยู่ผิดที่(Endometriosis)'
when g.dx = 228 then 'การหย่อนตัวออกมาของอวัยวะสืบพันธุ์สตรี(Female genital prolapse)'
when g.dx = 229 then 'ความผิดปกติอื่นที่ไม่ใช้การอักเสบของรังไข่ท่อรังไข่และเอ็นยึดมดลูก(Noninflammatory disorders of ovary, fallopian tube and broad ligament)'
when g.dx = 230 then 'ความผิดปกติของระดู(Disorders of menstruation)'
when g.dx = 231 then 'การหมดประจําเดือนและความผิดปกติอื่นในระยะหมดประจําเดือน(Menopausal and other perimenopausal disorders)'
when g.dx = 232 then 'ภาวะมีบุตรยากในสตรี(Female infertility)'
when g.dx = 233 then 'ความผิดปกติอื่นๆของท่อทางเดินปัสสาวะและสืบพันธุ์(Other disorders of genitourinary tract)'
when g.dx = 234 then 'แท้งเอง(Spontaneous abortion)'
when g.dx = 235 then 'การทําแท้งโดยเหตุผลทางการแพทย์(Medical abortion)'
when g.dx = 236 then 'การตั้งครรภ์อื่นๆที่สิ้นสุดโดยการแท้ง(Other pregnancies with abortive outcome)'
when g.dx = 237 then 'การบวม การมีโปรตีนในปัสสาวะ และความดันโลหิตสูงขณะตั้งครรภ์ระยะคลอด และระยะหลังคลอด(Oedema, proteinuria and hypertensive disorders in pregnancy,childbirth and the puerperium)'
when g.dx = 238 then 'รกเกาะต่ำ รกลอกตัวก่อนกําหนด และตกเลือดก่อนคลอด(Placenta praevia, premature separation of placenta and antepartum haemorrhage)'
when g.dx = 239 then 'การดูแล มารดาอื่น ๆที่มีปัญหาเกี่ยวกับทารกในครรภ์และถุงน้ำคร่ำ และปัญหาที่อาจจะเกิดได้ในระยะคลอด (Other maternal care related to fetus and amniotic cavity and possible delivery problems)'
when g.dx = 240 then 'การคลอดติดขัด(Obstructed labour)'
when g.dx = 241 then 'ตกเลือดหลังคลอด(Postpartum haemorrhage)'
when g.dx = 242 then 'ภาวะแทรกซ้อนอื่นๆของการตั้งครรภ์และการคลอด(Other complications of pregnancy and delivery)'
when g.dx = 243 then 'การคลอดของครรภ์เดี่ยว(Single spontaneous delivery)'
when g.dx = 244 then 'ภาวะแทรกซ้อนที่ส่วนใหญ่พบในระยะหลังคลอด และภาวะทางสูติกรรมอื่นๆ ที่มิได้ระบุรายละเอียด(Complications predominantly related to the puerperium and other obstetric conditions, not elsewhere classified)'
when g.dx = 245 then 'ทารกในครรภ์และแรกเกิดที่ได้รับผลจากปัจจัยทางมารดาและโรคแทรกในระยะตั้งครรภ์เจ็บครรภ์และคลอด(Fetus and newborn affected by maternal factors and by complications of pregnancy, labour and delivery )'
when g.dx = 246 then 'ทารกในครรภ์โตช้า ทารกในครรภ์ขาดสารอาหาร และความผิดปกติเกี่ยวกับการตั้งครรภ์ระยะสั้นและน้ำหนักทารกแรกเกิดน้อย(Slow fetal growth, fetal malnutrition and disorders related to short gestation and low birth weight)'
when g.dx = 247 then 'บาดเจ็บจากการคลอด(Birth trauma)'
when g.dx = 248 then 'ขาดออกซิเจนขณะอยู่ในโพรงมดลูก และภาวะแอสฟิกเซียเมื่อแรกเกิด(Intrauterine hypoxia and birth asphyxia)'
when g.dx = 249 then 'ภาวะหายใจผิดปกติอื่นๆในระยะปริกําเนิด(Other respiratory disorders originating in the perinatal period )'
when g.dx = 250 then 'การติดเชื้อแต่กําเนิดและโรคปาราสิต(Congenital infectious and parasitic diseases)'
when g.dx = 251 then 'การติดเชื้อเฉพาะอื่นๆในระยะปริกําเนิด(Other infections specific to the perinatal period)'
when g.dx = 252 then 'โรคเม็ดเลือดแตกของทารกในครรภ์และแรกเกิด(Haemolytic disease of fetus and newborn )'
when g.dx = 253 then 'บาดเจ็บจากการคลอด(Other conditions originating in the perinatal period)'
when g.dx = 254 then 'กระดูกสันหลังแยก(Spina bifida)'
when g.dx = 255 then 'ความผิดปกติอื่นๆแต่กําเนิดของระบบประสาท(Other congenital malformations of the nervous system)'
when g.dx = 256 then 'ความผิดปกติแต่กําเนิดของระบบไหลเวียนโลหิต(Congenital malformations of the circulatory system)'
when g.dx = 257 then 'ปากแหว่งและเพดานโหว่(Cleft lip and cleft palate)'
when g.dx = 258 then 'ลําไส้เล็กไม่มีตันและตีบ(Absence,atresia and stenosis of small intestine)'
when g.dx = 259 then 'ความผิดปกติแต่กําเนิดอื่นๆของระบบย่อยอาหาร(Other congenital malformations of the digestive system)'
when g.dx = 260 then 'อัณฑะไม่ลงถุง(Undescended testicle)'
when g.dx = 261 then 'ความผิดปกติอื่นๆของระบบสืบพันธุ์และทางเดินปัสสาวะ(Other malformations of the genitourinary system)'
when g.dx = 262 then 'ความพิการแต่กําเนิดของสะโพก(Congenital deformities of hip)'
when g.dx = 263 then 'ความพิการแต่กําเนิดของเท้า(Congenital deformities of feet)'
when g.dx = 264 then 'ความผิดปกติและความพิการแต่กําเนิดอื่นๆของระบบกล้ามเนื้อและโครงร่าง(Other congenital malformations and deformations of the musculoskeletal system)'
when g.dx = 265 then 'ความผิดปกติแต่กําเนิดอื่นๆ(Other congenital malformations)'
when g.dx = 266 then 'ความผิดปกติของโครโมโซมที่มิได้มีรหัสระบุไว้ที่อื่น(Chromosomal abnormalities, not elsewhere classified)'
when g.dx = 267 then 'ปวดท้องและปวดอุ้งเชิงกราน (Abdominal and pelvic pain)'
when g.dx = 268 then 'ไข้ไม่ทราบสาเหตุ(Fever of unknown origin)'
when g.dx = 269 then 'ชราภาพ(Senility)'
when g.dx = 270 then 'อาการ อาการแสดงและสิ่งผิดปกติที่พบจากการตรวจทางคลินิกและตรวจทาง ห้องปฏิบัติการที่มิได้มีรหัสระบุไว้(Other symptoms, signs and abnormal clinical and laboratory findings, not elsewhere classified)'
when g.dx = 271 then 'กระดูกแตกหักบริเวณกระโหลกศีรษะและกระดูกหน้า(Fracture of skull and facial bones)'
when g.dx = 272 then 'กระดูกคอ กระดูกซี่โครง หรือกระดูกเชิงกรานหัก(Fracture of neck, thorax or pelvis)'
when g.dx = 273 then 'กระดูกต้นขาแตก หัก ร้าว(Fracture of femur)'
when g.dx = 274 then 'กระดูกแตกหักของแขนขาอื่นๆ(Fractures of other limb bones)'
when g.dx = 275 then 'กระดูกแตกหักหลายบริเวณในร่างกาย(Fractures involving multiple body regions)'
when g.dx = 276 then 'กระดูกเคลื่อน เคล็ด ขัด บริเวณร้างกายหลายแห่งที่ระบุเฉพาะ(Dislocations, sprains and strains of specified and multiple body regions)'
when g.dx = 277 then 'การบาดเจ็บของตาและเบ้าตา(Injury of eye and orbit)'
when g.dx = 278 then 'การบาดเจ็บภายในกระโหลกศีรษะ(Intracranial injury)'
when g.dx = 279 then 'การบาดเจ็บของอวัยวะภายในอื่นๆ(Injury of other internal organs)'
when g.dx = 280 then 'การบาดเจ็บจากการบดอัดและการบาดเจ็บที่เกิดดจากตัดขาบรเวณร่างกายหลายแห่งที่ระบุเฉพาะ(Crushing injuries and traumatic amputations of specified and multiple body regions )'
when g.dx = 281 then 'การบาดเจ็บระบุเฉพาะอื่นๆ,ไม่ระบุเฉพาะและหลายบริเวณในร่างกาย(Other injuries of specified, unspecified and multiple body regions)'
when g.dx = 282 then 'ผลของวัตถุแปลกปลอมผ่านเข้าทางทวารธรรมชาติของร่างกาย(Effects of foreign body entering through natural orifice)'
when g.dx = 283 then 'แผลถูกความร้อนและถูกสารกัดกร่อน(Burns and corrosions)'
when g.dx = 284 then 'การเป็นพิษจากยา เครื่องยาและชีววัตถุ(Poisoning by drugs and biological substances)'
when g.dx = 285 then 'การเป็นพิษจากสารที่โดยส่วนใหญ่แล้วไม่ได้ใช้เป็นยา(Toxic effects of substances chiefly nonmedicinal as to source)'
when g.dx = 286 then 'กลุ่มอาการจากการทารุณ(Maltreatment syndrome)'
when g.dx = 287 then 'อื่นๆและที่มิได้ระบุผลของสาเหตุภายนอก(Other and unspecified effects of external causes)'
when g.dx = 288 then 'ภาวะแทรกซ้อนระยะแรกของการบาดเจ็บบางชนิด และภาวะแทรกซ้อนของการรักษาทางศัลยกรรมและอายุรกรรมที่มิได้มีรหัสระบุไว้ที่อื่น(Certain early complications of trauma and complications,of surgical and medical care not elsewhere classified)'
when g.dx = 289 then 'ผลระยะล่าของการบาดเจ็บ การเป็นพิษและผลที่ตามมาจากสาเหตุภายนอกอื่นๆ(Sequelae of injuries, poisoning and of other consequences of external causes)'
when g.dx = 290 then 'บุคคลขอรับบริการเพื่อการตรวจและชันสูตร(Persons encountering health services for examination and investigation)'
when g.dx = 291 then 'การติดเชื้อไวรัสโดยไม่มีอาการ(Asymptomatic human immunodeficiency virus [HIV] infection status)'
when g.dx = 292 then 'บุคคลที่มีอาการที่น่าจะเป็นอันตรายต่อสุขภาพที่เกี่ยวเนื่องกับโรคติดต่อ(Other persons with potential health hazards related to communicable disease)'
when g.dx = 293 then 'การรับบริการคุมกําเนิด(Contraceptive management)'
when g.dx = 294 then 'การตรวจคัดกรองก้อนการคลอด และการให้คําแนะนําเกี่ยวกับการตั้งครรภ์อื่นๆ(Antenatal screening and other supervision of pregnancy)'
when g.dx = 295 then 'การเกิดของทารกตามสถานที่เกิด(Liveborn infants according to place of birth)'
when g.dx = 296 then 'การดูแลและการตรวจหลังคลอด(Postpartum care and examination)'
when g.dx = 297 then 'บุคคลขอรับบริการสุขภาพ เพื่อหัตถการหรือการบริการสุขภาพที่ระบุเฉพาะ(Persons encountering health services for specific procedures and health care)'
when g.dx = 298 then 'บุคคลขอรับบริการสุขภาพด้วยเหตุผลอื่น(Persons encountering health services for other reasons)'
when g.dx = 299 then 'โควิด(Covid)'
else '' END AS disease_name,
    COALESCE(s.visit_count, 0) AS visit_count,
    COALESCE(s.person_count, 0) AS person_count
FROM disease_group g
LEFT JOIN summary s ON s.dx = g.dx
ORDER BY g.dx;

SQL;
    }

    private function buildDashboardData(array $rows, string $rankingBy): array
    {
        $allRows = collect($rows)
            ->map(function (array $row) {
                return [
                    'disease_group_no' => (int) ($row['disease_group_no'] ?? 0),
                    'disease_name' => trim((string) ($row['disease_name'] ?? '')),
                    'visit_count' => (int) ($row['visit_count'] ?? 0),
                    'person_count' => (int) ($row['person_count'] ?? 0),
                ];
            })
            ->filter(fn (array $row) => $row['disease_group_no'] > 0)
            ->values();

        /*
         * แสดงเฉพาะกลุ่มโรคที่พบข้อมูลจริง เพื่อลดตาราง 299 กลุ่มที่เป็นศูนย์
         */
        $activeRows = $allRows
            ->filter(fn (array $row) => $row['visit_count'] > 0)
            ->values();

        $sortKey = $rankingBy === 'person'
            ? 'person_count'
            : 'visit_count';

        $rankedRows = $activeRows
            ->sort(function (array $a, array $b) use ($sortKey) {
                $primary = $b[$sortKey] <=> $a[$sortKey];

                if ($primary !== 0) {
                    return $primary;
                }

                $secondaryKey = $sortKey === 'visit_count'
                    ? 'person_count'
                    : 'visit_count';

                $secondary = $b[$secondaryKey] <=> $a[$secondaryKey];

                if ($secondary !== 0) {
                    return $secondary;
                }

                return $a['disease_group_no'] <=> $b['disease_group_no'];
            })
            ->values()
            ->map(function (array $row, int $index) {
                $row['rank_no'] = $index + 1;
                return $row;
            });

        $top = $rankedRows->first();

        return [
            'summary' => [
                'total_visit_count' => (int) $activeRows->sum('visit_count'),
                'active_disease_count' => (int) $activeRows->count(),
                'empty_disease_count' => max(0, 299 - $activeRows->count()),

                'top_disease_name' => $top['disease_name'] ?? '-',
                'top_disease_group_no' => (int) ($top['disease_group_no'] ?? 0),
                'top_visit_count' => (int) ($top['visit_count'] ?? 0),
                'top_person_count' => (int) ($top['person_count'] ?? 0),

                /*
                 * ตัวเลขนี้เป็นผลรวมจำนวนคนในแต่ละกลุ่มโรค
                 * ห้ามตีความเป็นจำนวนผู้ป่วยไม่ซ้ำทั้งโรงพยาบาล
                 * เพราะผู้ป่วยหนึ่งคนอาจปรากฏได้หลายกลุ่มโรคในช่วงเวลาเดียวกัน
                 */
                'group_person_total' => (int) $activeRows->sum('person_count'),

                'ranking_label' => $rankingBy === 'person'
                    ? 'จำนวนคน'
                    : 'จำนวนครั้ง',
            ],

            'top10' => $rankedRows
                ->take(10)
                ->values()
                ->all(),

            'all_rows' => $rankedRows
                ->values()
                ->all(),
        ];
    }
}
