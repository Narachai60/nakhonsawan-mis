<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Services\HospitalWardInventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        OpdDiseaseRankController $opdDiseaseRankController,
        IpdDiseaseRankController $ipdDiseaseRankController
    ) {
        // Send the layout before running hospital database queries.
        if ($request->header('X-Dashboard-Content') !== '1') {
            return response()->view('dashboard-loading')
                ->header('Cache-Control', 'private, no-store')
                ->header('Vary', 'X-Dashboard-Content');
        }

        $today = Carbon::today('Asia/Bangkok');

        /*
         * ปีงบประมาณอัตโนมัติ: 1 ต.ค. - 30 ก.ย.
         * Dashboard จะแสดงข้อมูลตั้งแต่ต้นปีงบประมาณถึงวันนี้เท่านั้น
         */
        $fiscalEndYear = $today->month >= 10
            ? $today->year + 1
            : $today->year;

        $start = Carbon::create(
            $fiscalEndYear - 1,
            10,
            1,
            0,
            0,
            0,
            'Asia/Bangkok'
        )->toDateString();

        $end = Carbon::create(
            $fiscalEndYear,
            9,
            30,
            0,
            0,
            0,
            'Asia/Bangkok'
        )->toDateString();

        $fiscalYear = $fiscalEndYear + 543;
        $dashboardEndDate = $today->toDateString();

        // ================================================================
        // Population Pyramid
        // ================================================================
        $data = DB::connection('pgsql')
            ->table('patient')
            ->selectRaw("
                CASE
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 0 AND 4 THEN '0-4'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 5 AND 9 THEN '5-9'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 10 AND 14 THEN '10-14'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 15 AND 19 THEN '15-19'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 20 AND 24 THEN '20-24'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 25 AND 29 THEN '25-29'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 30 AND 34 THEN '30-34'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 35 AND 39 THEN '35-39'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 40 AND 44 THEN '40-44'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 45 AND 49 THEN '45-49'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 50 AND 54 THEN '50-54'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 55 AND 59 THEN '55-59'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 60 AND 64 THEN '60-64'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 65 AND 69 THEN '65-69'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 70 AND 74 THEN '70-74'
                    WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, birthday)) BETWEEN 75 AND 79 THEN '75-79'
                    ELSE '80+'
                END AS age_group,
                sex,
                COUNT(*) AS total
            ")
            ->where('chwpart', '60')
            ->where('amppart', '13')
            ->where('death', 'N')
            ->where('sex', '!=', '3')
            ->groupBy('age_group', 'sex')
            ->orderBy('age_group')
            ->get();

        $ageLabels = [
            '0-4', '5-9', '10-14', '15-19', '20-24', '25-29',
            '30-34', '35-39', '40-44', '45-49', '50-54',
            '55-59', '60-64', '65-69', '70-74', '75-79', '80+',
        ];

        $male = array_fill(0, count($ageLabels), 0);
        $female = array_fill(0, count($ageLabels), 0);

        foreach ($data as $row) {
            $index = array_search($row->age_group, $ageLabels, true);

            if ($index === false) {
                continue;
            }

            if ((string) $row->sex === '1') {
                $male[$index] = ((int) $row->total) * -1;
            } else {
                $female[$index] = (int) $row->total;
            }
        }

        $totalPopulation = collect($data)->sum('total');

        // ================================================================
        // OPD / NCD / ER วันนี้
        // ================================================================
        $opdToday = DB::connection('pgsql')
            ->table('vn_stat')
            ->whereDate('vstdate', $today)
            ->count();

        $ncdToday = DB::connection('pgsql')
            ->table('vn_stat')
            ->whereDate('vstdate', $today)
            ->where(function ($query) {
              $query->where(function ($q) {

    // 1. Diabetes Mellitus
    $q->where('pdx', 'like', 'E10%')
      ->orWhere('pdx', 'like', 'E11%')
      ->orWhere('pdx', 'like', 'E12%')
      ->orWhere('pdx', 'like', 'E13%')
      ->orWhere('pdx', 'like', 'E14%')

      // 2. Hypertension
      ->orWhere('pdx', 'like', 'I10%')
      ->orWhere('pdx', 'like', 'I11%')
      ->orWhere('pdx', 'like', 'I12%')
      ->orWhere('pdx', 'like', 'I13%')
      ->orWhere('pdx', 'like', 'I15%')

      // 3. Ischemic Heart Disease
      ->orWhere('pdx', 'like', 'I20%')
      ->orWhere('pdx', 'like', 'I21%')
      ->orWhere('pdx', 'like', 'I22%')
      ->orWhere('pdx', 'like', 'I23%')
      ->orWhere('pdx', 'like', 'I24%')
      ->orWhere('pdx', 'like', 'I25%')

      // 4. Cerebrovascular Disease / Stroke
      ->orWhere('pdx', 'like', 'I60%')
      ->orWhere('pdx', 'like', 'I61%')
      ->orWhere('pdx', 'like', 'I62%')
      ->orWhere('pdx', 'like', 'I63%')
      ->orWhere('pdx', 'like', 'I64%')
      ->orWhere('pdx', 'like', 'I65%')
      ->orWhere('pdx', 'like', 'I66%')
      ->orWhere('pdx', 'like', 'I67%')
      ->orWhere('pdx', 'like', 'I68%')
      ->orWhere('pdx', 'like', 'I69%')

      // 5. Chronic Respiratory Disease / COPD
      ->orWhere('pdx', 'like', 'J40%')
      ->orWhere('pdx', 'like', 'J41%')
      ->orWhere('pdx', 'like', 'J42%')
      ->orWhere('pdx', 'like', 'J43%')
      ->orWhere('pdx', 'like', 'J44%')
      ->orWhere('pdx', 'like', 'J45%')
      ->orWhere('pdx', 'like', 'J46%')
      ->orWhere('pdx', 'like', 'J47%')

      // 6. Cancer
      ->orWhere('pdx', 'like', 'C%')

      // 7. Chronic Kidney Disease
      ->orWhere('pdx', 'like', 'N18%');
});
            })
            ->count();

        $erToday = DB::connection('pgsql')
            ->table('er_regist')
            ->whereDate('vstdate', $today)
            ->count();

        // ================================================================
        // ผู้รับบริการตามจุดปัจจุบัน
        // ================================================================

        // ================================================================
        // Refer Summary
        // ================================================================
        $referSummary = $this->getReferSummary(
            $start,
            $end,
            $dashboardEndDate
        );

        // ================================================================
        // Ward / Admit Summary
        // ================================================================
        $wardSnapshot = (new HospitalWardInventory())->readCached(
            $today->toDateString(), Carbon::now('Asia/Bangkok')->toDateTimeImmutable(),
            (string) config('app.key'), config('hospital_flow')
        );
        // Pass only aggregate data to the summary cards. The same snapshot rules
        // are used by the map; HOME WARD and holding beds never enter IPD totals.
        $wardOverview = ['available'=>$wardSnapshot['available'], 'warnings'=>$wardSnapshot['warnings'] ?? []]
            + ($wardSnapshot['dashboard_summary'] ?? []);
        $inpatient = $wardOverview['inpatient'] ?? [];
        $ward = $inpatient['patients'] ?? null;
        $wardMale = $inpatient['male'] ?? null;
        $wardFemale = $inpatient['female'] ?? null;
        $newAdmitToday = $inpatient['new_today'] ?? null;
        $dischargeToday = $inpatient['discharged_today'] ?? null;
        $totalAdmit = $ward;
        $totalBeds = $inpatient['regular_beds'] ?? null;
        $emptyBeds = $inpatient['regular_free'] ?? null;

        // ================================================================
        // OPD Top 10 กลุ่มโรค
        // ================================================================
        try {
            $opdDiseaseDashboard = $opdDiseaseRankController->getDashboardData(
                $start,
                $dashboardEndDate,
                'visit'
            );

            $opdDiseaseSummary = $opdDiseaseDashboard['summary'] ?? [];

            $opdTop10 = collect($opdDiseaseDashboard['top10'] ?? [])
                ->map(function (array $row) {
                    return (object) [
                        'rank' => (int) ($row['rank_no'] ?? 0),
                        'icd10' => (string) ($row['disease_group_no'] ?? '-'),
                        'diagna' => (string) ($row['disease_name'] ?? '-'),
                        'count' => (int) ($row['visit_count'] ?? 0),
                        'person_count' => (int) ($row['person_count'] ?? 0),
                    ];
                })
                ->values()
                ->all();
        } catch (\Throwable $e) {
            report($e);

            $opdTop10 = [];
            $opdDiseaseSummary = $this->emptyDiseaseSummary();
        }

        // ================================================================
        // IPD Top 10 กลุ่มโรค
        // ================================================================
        /*
         * ใช้ IpdDiseaseRankController ที่คุณมีอยู่แล้วโดยตรง
         * จึงใช้ Mapping กลุ่มโรค 1-299 และ Cache ชุดเดียวกับ
         * หน้า “อันดับโรค IPD” โดยไม่ต้องเขียน SQL Mapping ซ้ำในไฟล์นี้
         *
         * IpdDiseaseRankController ปัจจุบันมี data(Request $request)
         * แต่ยังไม่มี getDashboardData() แบบ OPD จึงเรียก data() ภายใน
         * แล้วแปลงผลลัพธ์ให้ Blade เดิมใช้ field icd10 / diagna / count ได้ทันที
         */
        try {
            $ipdDiseaseRequest = Request::create(
                '/internal/dashboard-ipd-disease-rank',
                'GET',
                [
                    'start_date' => $start,
                    'end_date' => $dashboardEndDate,
                    'ranking_by' => 'visit',
                ]
            );

            $ipdDiseaseResponse = $ipdDiseaseRankController->data(
                $ipdDiseaseRequest
            );

            $ipdDiseasePayload = $ipdDiseaseResponse->getData(true);

            if (($ipdDiseasePayload['ok'] ?? false) !== true) {
                throw new \RuntimeException(
                    (string) ($ipdDiseasePayload['message'] ?? 'ไม่สามารถโหลดอันดับโรค IPD ได้')
                );
            }

            $ipdDiseaseSummary = $ipdDiseasePayload['summary'] ?? [];

            /*
             * ชื่อ field คงรูปแบบเดิมของ Dashboard Blade
             * ทำให้ส่วนแสดง $ipdTop10 เดิมไม่ต้องแก้ไข
             */
            $ipdTop10 = collect($ipdDiseasePayload['top10'] ?? [])
                ->map(function (array $row) {
                    return (object) [
                        'rank' => (int) ($row['rank_no'] ?? 0),
                        'icd10' => (string) ($row['disease_group_no'] ?? '-'),
                        'diagna' => (string) ($row['disease_name'] ?? '-'),
                        'count' => (int) ($row['visit_count'] ?? 0),
                        'person_count' => (int) ($row['person_count'] ?? 0),
                    ];
                })
                ->values()
                ->all();
        } catch (\Throwable $e) {
            report($e);

            /*
             * Dashboard ส่วนอื่นยังแสดงได้ แม้รายงานอันดับโรค IPD มีปัญหา
             */
            $ipdTop10 = [];
            $ipdDiseaseSummary = $this->emptyDiseaseSummary();
        }

        return response()->view('dashboard', [
            'dashboardPartial' => true,
            'fiscalYear' => $fiscalYear,

            'ageLabels' => $ageLabels,
            'male' => $male,
            'female' => $female,
            'totalPopulation' => $totalPopulation,

            'stats' => [
                'opd_today' => $opdToday,
                'ncd_today' => $ncdToday,
                'er_today' => $erToday,
            ],


            'referSummary' => $referSummary,
            'wardOverview' => $wardOverview,

            'wards' => [
                'all' => [
                    'label' => 'หอผู้ป่วยใน',
                    'admit' => $ward,
                    'beds' => $totalBeds,
                ],
                'male' => [
                    'admit' => $wardMale,
                ],
                'female' => [
                    'admit' => $wardFemale,
                ],
            ],

            'opdTop10' => $opdTop10,
            'opdDiseaseSummary' => $opdDiseaseSummary,

            /*
             * IPD กลุ่มโรค 1-299 จาก IpdDiseaseRankController
             * Blade เดิมสามารถวน $ipdTop10 ได้ทันที
             */
            'ipdTop10' => $ipdTop10,
            'ipdDiseaseSummary' => $ipdDiseaseSummary,

            'admitSummary' => [
                [
                    'label' => 'รับ Admit ใหม่วันนี้',
                    'count' => $newAdmitToday,
                    'color' => '#f97316',
                    'unit' => 'คน',
                ],
                [
                    'label' => 'จำหน่ายวันนี้',
                    'count' => $dischargeToday,
                    'color' => '#ec4899',
                    'unit' => 'คน',
                ],
                [
                    'label' => 'Admit ทั้งหมด',
                    'count' => $totalAdmit,
                    'color' => '#f59e0b',
                    'unit' => 'คน',
                ],
                [
                    'label' => 'เตียงว่างทั้งหมด',
                    'count' => $emptyBeds,
                    'color' => '#3b82f6',
                    'unit' => 'เตียง',
                ],
            ],
        ])->header('Cache-Control', 'private, no-store')
            ->header('Vary', 'X-Dashboard-Content');
    }

    /**
     * API สำหรับ Auto Refresh จุดบริการปัจจุบัน
     */
    public function currentDepartments()
    {
        try {
            $now = Carbon::now('Asia/Bangkok');
            $today = $now->toDateString();
            $summary = Cache::remember(
                'dashboard_current_departments_v2_' . $today,
                15,
                fn () => $this->getCurrentDepartmentSummary($today)
            );

            return response()->json([
                'ok' => true,
                'updated_at' => $now->format('d/m/Y H:i:s'),
                'total' => (int) ($summary['total'] ?? 0),
                'listed_total' => (int) ($summary['listed_total'] ?? 0),
                'items' => $summary['items'] ?? [],
            ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE)
                ->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => 'ไม่สามารถอัปเดตข้อมูลจุดบริการปัจจุบันได้',
            ], 500, [], JSON_INVALID_UTF8_SUBSTITUTE)
                ->header('Cache-Control', 'private, no-store');
        }
    }

    private function emptyDiseaseSummary(): array
    {
        return [
            'total_visit_count' => 0,
            'active_disease_count' => 0,
            'empty_disease_count' => 299,
            'top_disease_name' => '-',
            'top_disease_group_no' => 0,
            'top_visit_count' => 0,
            'top_person_count' => 0,
            'group_person_total' => 0,
            'ranking_label' => 'จำนวนครั้ง',
        ];
    }

    /**
     * สรุป Refer สำหรับหน้า Dashboard โดย Query ตรงจาก mysql2
     *
     * Refer Back ถูก query แยกออกจาก Refer Out / Refer In โดยตั้งใจ
     * เพื่อให้หน้าหลักเดิมยังแสดงยอด Refer Out / Refer In ได้ แม้ข้อมูล
     * Refer Back หรือ collation ของตารางเก่ามีปัญหา
     */
    private function getReferSummary(
        string $startDate,
        string $endDate,
        string $today
    ): array {
        $default = [
            'available' => true,
            'message' => null,

            'out_today' => 0,
            'in_today' => 0,

            'out_fiscal' => 0,
            'in_fiscal' => 0,

            'back_available' => true,
            'back_message' => null,
            'back_today' => 0,
            'back_fiscal' => 0,

            'top_out_destinations' => [],
            'top_in_sources' => [],
            'top_back_sources' => [],
        ];

        try {
            return Cache::remember(
                'dashboard_refer_summary_v8_' . md5(
                    implode('|', [$startDate, $endDate, $today])
                ),
                now()->addSeconds(60),
                function () use ($startDate, $endDate, $today) {
                    $connection = DB::connection('mysql2');

                    /*
                     * ส่วนเดิม: Refer Out / Refer In
                     * Query แยกจาก Refer Back เพื่อป้องกันไม่ให้ Refer Back
                     * ส่งผลกระทบกับการ์ดเดิม หากตารางนั้นมีปัญหา
                     */
                    $summaryRows = $connection->select(
                        $this->referSummarySql(),
                        [
                            'start_date_out' => $startDate,
                            'end_date_out' => $endDate,
                            'start_date_in' => $startDate,
                            'end_date_in' => $endDate,
                            'today_out' => $today,
                            'today_in' => $today,
                        ]
                    );

                    $summaryRow = count($summaryRows) > 0
                        ? (array) $summaryRows[0]
                        : [];

                    $topOutRows = $connection->select(
                        $this->referOutDestinationSql(),
                        [
                            'start_date_out' => $startDate,
                            'end_date_out' => $endDate,
                        ]
                    );

                    $topInRows = $connection->select(
                        $this->referInSourceSql(),
                        [
                            'start_date_in' => $startDate,
                            'end_date_in' => $endDate,
                        ]
                    );

                    /*
                     * ส่วนใหม่: Refer Back
                     *
                     * แยก try/catch ไว้เฉพาะส่วนนี้ หากชื่อฟิลด์ ตาราง หรือ
                     * collation ของฐาน Refer Back มีปัญหา ส่วน Refer Out/In
                     * ที่หน้า Dashboard จะไม่เป็นศูนย์ตามไปด้วย
                     */
                    $backAvailable = true;
                    $backMessage = null;
                    $backSummaryRow = [
                        'back_today' => 0,
                        'back_fiscal' => 0,
                    ];
                    $topBackRows = [];

                    try {
                        $backSummaryRows = $connection->select(
                            $this->referBackSummarySql(),
                            [
                                'start_date_back' => $startDate,
                                'end_date_back' => $endDate,
                                'today_back' => $today,
                            ]
                        );

                        $backSummaryRow = count($backSummaryRows) > 0
                            ? (array) $backSummaryRows[0]
                            : $backSummaryRow;

                        $topBackRows = $connection->select(
                            $this->referBackSourceSql(),
                            [
                                'start_date_back' => $startDate,
                                'end_date_back' => $endDate,
                            ]
                        );
                    } catch (\Throwable $e) {
                        report($e);

                        $backAvailable = false;
                        $backMessage = 'ไม่สามารถโหลดข้อมูล Refer Back ได้ในขณะนี้';
                    }

                    return [
                        'available' => true,
                        'message' => null,

                        'out_today' => (int) ($summaryRow['out_today'] ?? 0),
                        'in_today' => (int) ($summaryRow['in_today'] ?? 0),

                        'out_fiscal' => (int) ($summaryRow['out_fiscal'] ?? 0),
                        'in_fiscal' => (int) ($summaryRow['in_fiscal'] ?? 0),

                        'back_available' => $backAvailable,
                        'back_message' => $backMessage,
                        'back_today' => (int) ($backSummaryRow['back_today'] ?? 0),
                        'back_fiscal' => (int) ($backSummaryRow['back_fiscal'] ?? 0),

                        'top_out_destinations' => collect($topOutRows)
                            ->map(fn ($row) => (array) $row)
                            ->map(function (array $row) {
                                return [
                                    'hospital_code' => (string) ($row['hospital_code'] ?? '-'),
                                    'hospital_name' => (string) ($row['hospital_name'] ?? '-'),
                                    'total' => (int) ($row['total'] ?? 0),
                                ];
                            })
                            ->values()
                            ->all(),

                        'top_in_sources' => collect($topInRows)
                            ->map(fn ($row) => (array) $row)
                            ->map(function (array $row) {
                                return [
                                    'hospital_code' => (string) ($row['hospital_code'] ?? '-'),
                                    'hospital_name' => (string) ($row['hospital_name'] ?? '-'),
                                    'total' => (int) ($row['total'] ?? 0),
                                ];
                            })
                            ->values()
                            ->all(),

                        'top_back_sources' => collect($topBackRows)
                            ->map(fn ($row) => (array) $row)
                            ->map(function (array $row) {
                                return [
                                    'hospital_code' => null,
                                    'hospital_name' => $this->referBackSourceDisplayName($row),
                                    'total' => (int) ($row['total'] ?? 0),
                                ];
                            })
                            ->values()
                            ->all(),
                    ];
                }
            );
        } catch (\Throwable $e) {
            report($e);

            return array_merge($default, [
                'available' => false,
                'message' => 'ไม่สามารถโหลดข้อมูลรีเฟอร์ได้ในขณะนี้',
            ]);
        }
    }

    private function referBackSourceDisplayName(array $row): string
    {
        /*
         * referback_reply.from_hospname เป็นชื่อโรงพยาบาลต้นทางจริง
         * จึงใช้ตรง ๆ และไม่ต้อง JOIN hospcode หรือใช้ refer_hospcode
         * (ซึ่งในชุดข้อมูลนี้เป็นรหัสของโรงพยาบาลปลายทาง/ผู้รับกลับ)
         */
        $hospitalName = trim((string) ($row['hospital_name'] ?? ''));

        return $hospitalName !== ''
            ? $hospitalName
            : 'ไม่ระบุโรงพยาบาลต้นทาง';
    }

    private function referSummarySql(): string
    {
        return <<<'SQL'
SELECT
    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_OUT'
                 AND base.refer_date_value = :today_out
                    THEN 1
                ELSE 0
            END
        ),
        0
    ) AS out_today,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_IN'
                 AND base.refer_date_value = :today_in
                    THEN 1
                ELSE 0
            END
        ),
        0
    ) AS in_today,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_OUT' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS out_fiscal,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_IN' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS in_fiscal

FROM (
    SELECT
        'REFER_OUT' AS source_type,
        DATE(ro.refer_date) AS refer_date_value
    FROM referout ro
    WHERE ro.refer_date IS NOT NULL
      AND ro.refer_date >= :start_date_out
      AND ro.refer_date < DATE_ADD(:end_date_out, INTERVAL 1 DAY)

    UNION ALL

    SELECT
        'REFER_IN' AS source_type,
        DATE(rr.referout_date) AS refer_date_value
    FROM referout_reply rr
    WHERE rr.referout_date IS NOT NULL
      AND rr.referout_date >= :start_date_in
      AND rr.referout_date < DATE_ADD(:end_date_in, INTERVAL 1 DAY)
) base
SQL;
    }

    /**
     * สรุป Refer Back จากตาราง referback_reply
     *
     * referback_reply คือข้อมูลตอบกลับ/รับกลับจริงของ Refer Back
     * จึงใช้ referback_date เป็นวันที่อ้างอิงของรายการ แทน refer_date
     * ที่อยู่ในตาราง referback เดิม
     */
    private function referBackSummarySql(): string
    {
        return <<<'SQL'
SELECT
    COALESCE(
        SUM(
            CASE
                WHEN DATE(rb.referback_date) = :today_back THEN 1
                ELSE 0
            END
        ),
        0
    ) AS back_today,

    COUNT(*) AS back_fiscal

FROM referback_reply rb

WHERE rb.referback_date IS NOT NULL
  AND rb.referback_date >= :start_date_back
  AND rb.referback_date < DATE_ADD(:end_date_back, INTERVAL 1 DAY)
SQL;
    }

    private function referOutDestinationSql(): string
    {
        return <<<'SQL'
SELECT
    COALESCE(
        NULLIF(source_data.hospital_code_raw, ''),
        '-'
    ) AS hospital_code,

    COALESCE(
        MAX(NULLIF(TRIM(h.hospname), '')),
        CONCAT(
            'รพ.รหัส ',
            COALESCE(
                NULLIF(source_data.hospital_code_raw, ''),
                'ไม่ระบุ'
            )
        )
    ) AS hospital_name,

    COUNT(*) AS total

FROM (
    SELECT
        TRIM(ro.refer_hospcode) AS hospital_code_raw
    FROM referout ro
    WHERE ro.refer_date IS NOT NULL
      AND ro.refer_date >= :start_date_out
      AND ro.refer_date < DATE_ADD(:end_date_out, INTERVAL 1 DAY)
) source_data

LEFT JOIN hospcode h
    ON TRIM(h.hospcode) = source_data.hospital_code_raw

GROUP BY
    source_data.hospital_code_raw

ORDER BY
    total DESC,
    hospital_name ASC

LIMIT 5
SQL;
    }

    private function referInSourceSql(): string
    {
        return <<<'SQL'
SELECT
    COALESCE(
        NULLIF(source_data.hospital_code_raw, ''),
        '-'
    ) AS hospital_code,

    COALESCE(
        MAX(NULLIF(TRIM(h.hospname), '')),
        CONCAT(
            'รพ.รหัส ',
            COALESCE(
                NULLIF(source_data.hospital_code_raw, ''),
                'ไม่ระบุ'
            )
        )
    ) AS hospital_name,

    COUNT(*) AS total

FROM (
    SELECT
        COALESCE(
            NULLIF(TRIM(rr.hcode), ''),
            NULLIF(TRIM(rr.refer_hospcode), '')
        ) AS hospital_code_raw
    FROM referout_reply rr
    WHERE rr.referout_date IS NOT NULL
      AND rr.referout_date >= :start_date_in
      AND rr.referout_date < DATE_ADD(:end_date_in, INTERVAL 1 DAY)
) source_data

LEFT JOIN hospcode h
    ON TRIM(h.hospcode) = source_data.hospital_code_raw

GROUP BY
    source_data.hospital_code_raw

ORDER BY
    total DESC,
    hospital_name ASC

LIMIT 5
SQL;
    }

    /**
     * 5 อันดับโรงพยาบาลต้นทาง Refer Back ในปีงบประมาณ
     *
     * ใช้ referback_reply.from_hospname โดยตรง เพราะเป็นชื่อโรงพยาบาล
     * ต้นทางตามข้อมูล Refer Back จริง ส่วน refer_hospcode ในชุดข้อมูลนี้
     * ไม่ใช่ตัวที่ควรใช้จัดอันดับต้นทาง.
     *
     * CONVERT(... USING utf8mb4) ทำให้ข้อความจากตารางที่ใช้ TIS-620
     * ส่งกลับมาที่ Laravel เป็น UTF-8 และไม่ใช้ COALESCE กับข้อความไทย
     * ใน SQL จึงไม่ชน collation tis620_thai_ci / utf8mb4_unicode_ci.
     */
    private function referBackSourceSql(): string
    {
        return <<<'SQL'
SELECT
    TRIM(CONVERT(rb.from_hospname USING utf8mb4)) AS hospital_name,
    COUNT(*) AS total

FROM referback_reply rb

WHERE rb.referback_date IS NOT NULL
  AND rb.referback_date >= :start_date_back
  AND rb.referback_date < DATE_ADD(:end_date_back, INTERVAL 1 DAY)
  AND rb.from_hospname IS NOT NULL
  AND CHAR_LENGTH(TRIM(rb.from_hospname)) > 0

GROUP BY TRIM(CONVERT(rb.from_hospname USING utf8mb4))

ORDER BY
    total DESC,
    hospital_name ASC

LIMIT 5
SQL;
    }

    private function currentDepartmentDefinitions(): array
    {
        return [
            ['code' => '001', 'name' => 'ห้องชันสูตรโรค'],
            ['code' => '005', 'name' => 'แพทย์แผนไทย'],
            ['code' => '006', 'name' => 'ห้องเวชระเบียน'],
            ['code' => '007', 'name' => 'ห้องการเงิน'],
            ['code' => '008', 'name' => 'หลังพบแพทย์'],
            ['code' => '009', 'name' => 'ห้องตรวจ'],
            ['code' => '010', 'name' => 'ห้องเภสัชกรรม'],
            ['code' => '011', 'name' => 'ห้องทันตกรรม'],
            ['code' => '012', 'name' => 'ส่งเสริม-ป้องกัน'],
            ['code' => '013', 'name' => 'ศูนย์รวมใจ'],
            ['code' => '014', 'name' => 'PCU'],
            ['code' => '016', 'name' => 'กายภาพบำบัดและฟื้นฟู'],
            ['code' => '017', 'name' => 'ห้องรังสีวิทยา'],
            ['code' => '021', 'name' => 'คลินิกให้การปรึกษา'],
            ['code' => '022', 'name' => 'คลินิกโรคเรื้อรัง'],
            ['code' => '023', 'name' => 'คลินิกกัญชาทางการแพทย์'],
            ['code' => '024', 'name' => 'คลินิกสุขภาพจิต'],
            ['code' => '025', 'name' => 'คลินิกไตเรื้อรัง'],
            ['code' => '026', 'name' => 'คลินิกหอบหืด/ถุงลมโป่งพอง'],
            ['code' => '027', 'name' => 'คลินิกความดันโลหิตสูง'],
            ['code' => '028', 'name' => 'คลินิกวัณโรค'],
            ['code' => '029', 'name' => 'คลินิกฝากครรภ์'],
            ['code' => '030', 'name' => 'ห้องอุบัติเหตุฉุกเฉิน'],
            ['code' => '031', 'name' => 'แผนกผู้ป่วยนอก'],
            ['code' => '034', 'name' => 'ส่งยากลับบ้าน'],
            ['code' => '038', 'name' => 'คลินิกเบาหวาน'],
            ['code' => '039', 'name' => 'งานประกัน'],
            ['code' => '040', 'name' => 'วัดสัญญาณชีพ'],
            ['code' => '041', 'name' => 'คลินิกตับอักเสบ (รักษ์ตับ)'],
            ['code' => '042', 'name' => 'คลินิกแพทย์ทางไกล'],
            ['code' => '043', 'name' => 'ผู้ป่วยนอกรายใหม่'],
            ['code' => '044', 'name' => 'โภชนาการ'],
            ['code' => '045', 'name' => 'หอผู้ป่วยใน'],
            ['code' => '046', 'name' => 'กลับบ้าน'],
            ['code' => '051', 'name' => 'Telemed'],
            ['code' => '052', 'name' => 'Home Ward'],
            ['code' => '053', 'name' => 'รพ.สต. / เครือข่าย'],
        ];
    }

    private function getCurrentDepartmentSummary(?string $today = null): array
    {
        $today = $today ?: Carbon::now('Asia/Bangkok')->toDateString();
        $definitions = $this->currentDepartmentDefinitions();
        $departmentCodes = array_column($definitions, 'code');

        $rows = DB::connection('pgsql')
            ->table('ovst')
            ->selectRaw("
                TRIM(cur_dep::text) AS department_code,
                COUNT(DISTINCT vn) AS visit_count
            ")
            ->where('vstdate', $today)
            ->whereIn('cur_dep', $departmentCodes)
            ->groupByRaw('TRIM(cur_dep::text)')
            ->get();

        $countByCode = $rows
            ->mapWithKeys(function ($row) {
                return [
                    trim((string) $row->department_code) => (int) $row->visit_count,
                ];
            })
            ->all();

        $items = collect($definitions)
            ->map(function (array $department) use ($countByCode) {
                $department['count'] = (int) (
                    $countByCode[$department['code']] ?? 0
                );

                return $department;
            })
            ->values()
            ->all();

        $total = (int) (
            DB::connection('pgsql')
                ->table('ovst')
                ->where('vstdate', $today)
                ->selectRaw('COUNT(DISTINCT vn) AS total')
                ->value('total') ?? 0
        );

        return [
            'items' => $items,
            'total' => $total,
            'listed_total' => collect($items)->sum('count'),
        ];
    }
}
