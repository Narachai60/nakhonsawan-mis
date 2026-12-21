<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HospitalFlowSource
{
    private const SCHEMA_CACHE_TTL = 900; // 15 minutes
    private const VN_CHUNK_SIZE = 500;

    private array $columns = [];
    private array $warnings = [];

    private function columns(string $table): array
    {
        if (isset($this->columns[$table])) {
            return $this->columns[$table];
        }

        $loader = static function () use ($table): array {
            try {
                return Schema::connection('pgsql')->getColumnListing($table);
            } catch (\Throwable $e) {
                report($e);

                return [];
            }
        };

        try {
            $cacheKey = 'hospital_flow_schema_cols_v1_' . $table;
            $cols = Cache::remember($cacheKey, self::SCHEMA_CACHE_TTL, $loader);
        } catch (\Throwable $e) {
            $cols = $loader();
        }

        $this->columns[$table] = is_array($cols) ? $cols : [];

        return $this->columns[$table];
    }

    private function rows(string $table, array $vns, array $fields, bool $warnMissingColumns = true): array
    {
        if ($vns === []) {
            return [];
        }

        $columns = $this->columns($table);
        if (!in_array('vn', $columns, true)) {
            $this->warnings[] = 'ไม่มีข้อมูลจาก ' . $table;

            return [];
        }

        $select = array_values(array_intersect(array_unique(array_merge(['vn'], $fields)), $columns));
        if ($warnMissingColumns) {
            foreach ($fields as $field) {
                if (!in_array($field, $columns, true)) {
                    $this->warnings[] = 'ไม่มีคอลัมน์ ' . $table . '.' . $field;
                }
            }
        }

        $result = [];
        foreach (array_chunk($vns, self::VN_CHUNK_SIZE) as $chunk) {
            $chunkRows = DB::connection('pgsql')
                ->table($table)
                ->whereIn('vn', $chunk)
                ->select($select)
                ->get();
            foreach ($chunkRows as $row) {
                $result[] = (array) $row;
            }
        }

        return $result;
    }

    public function read(string $date, bool $replay): array
    {
        $this->warnings = [];

        $requiredOvst = ['vn', 'vstdate', 'vsttime', 'main_dep', 'cur_dep', 'cur_dep_time', 'pt_subtype', 'oqueue', 'an'];
        $ovstCols = $this->columns('ovst');
        if (array_diff($requiredOvst, $ovstCols)) {
            throw new \RuntimeException('โครงสร้าง ovst ไม่ครบ');
        }

        $ovstSelect = $requiredOvst;
        if (in_array('spclty', $ovstCols, true)) {
            $ovstSelect[] = 'spclty';
        } else {
            $this->warnings[] = 'ไม่มีคอลัมน์ ovst.spclty';
        }
        if (in_array('ovstost', $ovstCols, true)) {
            $ovstSelect[] = 'ovstost';
        }

        foreach ([
            'service_time' => ['vn'],
            'visit_pttype' => ['vn', 'confirm_and_locked', 'confirm_and_locked_datetime'],
        ] as $table => $fields) {
            if (array_diff($fields, $this->columns($table))) {
                throw new \RuntimeException('โครงสร้าง ' . $table . ' ไม่ครบ');
            }
        }

        // WIN874-safe ASCII SQL via query builder only.
        $visits = DB::connection('pgsql')
            ->table('ovst')
            ->where('vstdate', $date)
            ->select($ovstSelect)
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        $vns = array_values(array_unique(array_filter(
            array_map(static fn ($r) => trim((string) ($r['vn'] ?? '')), $visits),
            static fn ($vn) => $vn !== ''
        )));

        $departments = DB::connection('pgsql')
            ->table('kskdepartment')
            ->select(['depcode', 'department'])
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        $ovstostLookup = [];
        try {
            $ostCols = $this->columns('ovstost');
            if (in_array('ovstost', $ostCols, true) && in_array('name', $ostCols, true)) {
                $ovstostLookup = DB::connection('pgsql')
                    ->table('ovstost')
                    ->select(['ovstost', 'name'])
                    ->get()
                    ->map(fn ($r) => (array) $r)
                    ->all();
            }
        } catch (\Throwable $error) {
            report($error);
        }

        $data = [
            'ovst' => $visits,
            'kskdepartment' => $departments,
            'ovstost_lookup' => $ovstostLookup,
            'patient_demographics' => [],
            'service_time' => [],
            'opd_dep_queue' => [],
            'ovst_service_time' => [],
            'rcpt_print' => [],
            'visit_pttype' => [],
            'er_regist' => [],
            'lab_head' => [],
            'xray_head' => [],
            'dtmain' => [],
            'rx_operator' => [],
        ];

        if ($vns === []) {
            $data['warnings'] = array_values(array_unique($this->warnings));

            return $data;
        }

        // One batch read for all avatars. HN is used only in the join, never selected or sent to the browser.
        try {
            $patientColumns = $this->columns('patient');
            if (!in_array('hn', $ovstCols, true) || !in_array('hn', $patientColumns, true)) {
                $this->warnings[] = 'ข้อมูลเพศ/วันเกิดไม่ครบ ใช้ตัวละครไม่ระบุในส่วนที่ไม่มีข้อมูล';
            } else {
                $fields = array_values(array_intersect(['sex', 'birthday'], $patientColumns));
                if (count($fields) < 2) {
                    $this->warnings[] = 'ข้อมูลเพศ/วันเกิดไม่ครบ ใช้ตัวละครไม่ระบุในส่วนที่ไม่มีข้อมูล';
                }
                if ($fields !== []) {
                    $data['patient_demographics'] = DB::connection('pgsql')
                        ->table('ovst as o')
                        ->leftJoin('patient as p', 'p.hn', '=', 'o.hn')
                        ->where('o.vstdate', $date)
                        ->select(array_merge(['o.vn'], array_map(static fn ($field) => 'p.' . $field, $fields)))
                        ->get()
                        ->map(fn ($r) => (array) $r)
                        ->all();
                }
            }
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านเพศ/ช่วงวัยไม่ได้ ใช้ตัวละครไม่ระบุชั่วคราว';
        }

        // Real populated Maewong HOSxP XE v4 service_time slots (dead service4/11/12/16 excluded).
        $serviceFields = [];
        foreach ([1, 2, 3, 5, 6, 7, 9, 10] as $slot) {
            $serviceFields[] = 'service' . $slot;
            $serviceFields[] = 'service' . $slot . '_dep';
        }
        try {
            $data['service_time'] = $this->rows('service_time', $vns, $serviceFields, false);
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านตาราง service_time ไม่ได้ จึงใช้ข้อมูลเวลาจากตารางอื่นแทน';
        }

        try {
            $data['opd_dep_queue'] = $this->rows(
                'opd_dep_queue',
                $vns,
                ['depcode', 'queue_datetime', 'accept_datetime', 'finish_datetime', 'tx_status', 'day_queue_no'],
                false
            );
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านประวัติคิวรายจุดไม่ได้ จึงใช้เฉพาะหลักฐานเวลาอื่น';
        }

        try {
            $data['ovst_service_time'] = $this->rows(
                'ovst_service_time',
                $vns,
                [
                    'ovst_service_time_id',
                    'depcode',
                    'ovst_service_time_type_code',
                    'service_begin_datetime',
                    'service_end_datetime',
                    'service_time_second',
                ],
                true
            );
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านข้อมูล ovst_service_time ไม่ได้ จึงใช้ข้อมูลเวลาจากตารางอื่นแทน';
        }

        try {
            $data['rcpt_print'] = $this->rows('rcpt_print', $vns, ['bill_date_time', 'bill_date', 'bill_time'], false);
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านข้อมูลใบเสร็จ rcpt_print ไม่ได้';
        }

        try {
            $data['visit_pttype'] = $this->rows('visit_pttype', $vns, ['confirm_and_locked', 'confirm_and_locked_datetime']);
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านสถานะปิดสิทธิ visit_pttype ไม่ได้';
        }

        try {
            $erCols = $this->columns('er_regist');
            if (!in_array('vn', $erCols, true) || !in_array('enter_er_time', $erCols, true)) {
                $this->warnings[] = 'โครงสร้าง er_regist ไม่ครบ ข้อมูลห้องฉุกเฉินอาจไม่สมบูรณ์';
            } else {
                $data['er_regist'] = $this->rows(
                    'er_regist',
                    $vns,
                    ['enter_er_time', 'doctor_tx_time', 'finish_time', 'leave_datetime', 'disposition_decision_datetime', 'update_datetime', 'er_leave_status_id', 'observe'],
                    false
                );
            }
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านข้อมูลห้องฉุกเฉิน er_regist ไม่ได้';
        }

        // lab_head: graceful optional columns; includes pre-ordered labs linked to today's VNs.
        try {
            $mapping = config('hospital_flow.lab_columns', [
                'vn' => 'vn',
                'id' => 'lab_order_number',
                'order_date' => 'order_date',
                'order_time' => 'order_time',
                'receive_date' => 'receive_date',
                'receive_time' => 'receive_time',
                'report_date' => 'report_date',
                'report_time' => 'report_time',
                'item_count' => 'item_count',
            ]);
            $labColumns = $this->columns('lab_head');
            $labVn = (string) ($mapping['vn'] ?? 'vn');
            if (in_array($labVn, $labColumns, true)) {
                $select = [];
                foreach ($mapping as $alias => $column) {
                    if (in_array($column, $labColumns, true)) {
                        $select[] = $column . ' as ' . $alias;
                    } else {
                        $this->warnings[] = 'ไม่มีคอลัมน์ lab_head.' . $column;
                    }
                }
                if ($select !== []) {
                    $labRows = [];
                    foreach (array_chunk($vns, self::VN_CHUNK_SIZE) as $chunk) {
                        $chunkRows = DB::connection('pgsql')
                            ->table('lab_head')
                            ->whereIn($labVn, $chunk)
                            ->select($select)
                            ->get();
                        foreach ($chunkRows as $row) {
                            $labRows[] = (array) $row;
                        }
                    }
                    $data['lab_head'] = $labRows;
                }
            } else {
                $this->warnings[] = 'ยังจับคู่ VN ของ lab_head ไม่ได้';
            }
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านข้อมูลแล็บ lab_head ไม่ได้';
        }

        // xray_head: graceful read for 017 X-Ray zone.
        try {
            $xrayCols = $this->columns('xray_head');
            if (in_array('vn', $xrayCols, true)) {
                $data['xray_head'] = $this->rows(
                    'xray_head',
                    $vns,
                    [
                        'order_date',
                        'order_time',
                        'order_date_time',
                        'xray_date',
                        'xray_time',
                        'begin_date',
                        'begin_time',
                        'report_date',
                        'report_time',
                        'report_date_time',
                    ],
                    false
                );
            } else {
                $this->warnings[] = 'ไม่มีข้อมูลจาก xray_head';
            }
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านข้อมูลรังสีวิทยา xray_head ไม่ได้';
        }

        // dtmain: graceful read for 011 Dental begin/end times.
        try {
            $dtCols = $this->columns('dtmain');
            if (in_array('vn', $dtCols, true)) {
                $data['dtmain'] = $this->rows('dtmain', $vns, ['vstdate', 'begin_time', 'end_time'], false);
            } else {
                $this->warnings[] = 'ไม่มีข้อมูลจาก dtmain';
            }
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านข้อมูลทันตกรรม dtmain ไม่ได้';
        }

        // rx_operator: PDPA-safe VN + department presence check only (never select staff/login columns on public endpoint).
        try {
            $rxCols = $this->columns('rx_operator');
            if (in_array('vn', $rxCols, true)) {
                $rxSelect = ['vn'];
                foreach (['rx_depcode', 'pay_depcode'] as $depCol) {
                    if (in_array($depCol, $rxCols, true)) {
                        $rxSelect[] = $depCol;
                    }
                }
                $rxRows = [];
                foreach (array_chunk($vns, self::VN_CHUNK_SIZE) as $chunk) {
                    $chunkRows = DB::connection('pgsql')
                        ->table('rx_operator')
                        ->whereIn('vn', $chunk)
                        ->select($rxSelect)
                        ->distinct()
                        ->get();
                    foreach ($chunkRows as $row) {
                        $rxRows[] = (array) $row;
                    }
                }
                $data['rx_operator'] = $rxRows;
            }
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[] = 'ยังอ่านข้อมูลใบสั่งยา rx_operator ไม่ได้';
        }

        $data['warnings'] = array_values(array_unique($this->warnings));

        return $data;
    }
}
