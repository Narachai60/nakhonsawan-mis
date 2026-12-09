<?php

namespace App\Services;

class OpdReportMetrics
{
    public function visitFields(array $config): string
    {
        return "jsonb_build_object('cur_dep',to_jsonb(o)->>'cur_dep','cur_dep_time',to_jsonb(o)->>'cur_dep_time')";
    }

    public function availability(array $schema, array $config): array
    {
        $has = fn($table, $fields) => !array_diff($fields, $schema[$table] ?? []);
        $appointmentColumn = $this->identifier($config['appointment_department_column'] ?? 'depcode');
        return [
            'appointments' => $has('oapp', ['hn', 'nextdate', $appointmentColumn]),
            'cancellations' => $has('ovst_cancel', ['vn','hn','cancel_date']),
            'cancellation_first_department' => $has('ovst_service_time', ['vn','depcode','service_begin_datetime','ovst_service_time_id']),
            'current_department' => $has('ovst', ['cur_dep']),
            'service' => $has('service_time', ['vn','service11','service5','service12','service6','service16']),
            'rights' => $has('visit_pttype', ['vn', 'confirm_and_locked']),
        ];
    }

    public function sql(array $schema, array $config): string
    {
        $available = $this->availability($schema, $config);
        $service = $available['service']
            ? 'SELECT s.vn, to_jsonb(s) AS row FROM service_time s JOIN base b ON b.vn=s.vn'
            : 'SELECT NULL::text AS vn, NULL::jsonb AS row WHERE FALSE';
        $rights = $available['rights']
            ? "SELECT r.vn, bool_and(COALESCE(upper(trim(r.confirm_and_locked::text))='Y',false)) AS locked FROM visit_pttype r JOIN base b ON b.vn=r.vn GROUP BY r.vn"
            : 'SELECT NULL::text AS vn, false AS locked WHERE FALSE';
        $cancellations = $available['cancellations']
            ? "SELECT NULLIF(trim(c.vn::text),'') AS vn,NULLIF(trim(c.hn::text),'') AS hn,
                (c.cancel_date BETWEEN p.d1 AND p.d2) AS in_report
                FROM ovst_cancel c CROSS JOIN params p
                WHERE c.cancel_date<=p.as_of::date AND (c.cancel_date BETWEEN p.d1 AND p.d2 OR EXISTS(SELECT 1 FROM base b WHERE b.vn=c.vn))"
            : 'SELECT NULL::text AS vn,NULL::text AS hn,false AS in_report WHERE FALSE';
        $canMapCancellations = $available['cancellations'] && $available['cancellation_first_department'];
        $firstDepartment = $canMapCancellations ? <<<'SQL'
SELECT DISTINCT ON (s.vn) s.vn, NULLIF(btrim(s.depcode::text), '') AS depcode
FROM ovst_service_time s
JOIN (
    SELECT DISTINCT vn FROM metric_cancellation_source WHERE in_report AND vn IS NOT NULL
) c ON c.vn = s.vn
ORDER BY s.vn, s.service_begin_datetime NULLS LAST, s.ovst_service_time_id
SQL
            : 'SELECT NULL::text AS vn, NULL::text AS depcode WHERE FALSE';
        $roles = $config['service_departments'] ?? [
            'service4'=>['031'], 'service11'=>['031'], 'service5'=>['009'],
            'service12'=>['009'], 'service6'=>['010'], 'service16'=>['010'],
        ];
        $roleRows = [];
        foreach (['service4','service11','service5','service12','service6','service16'] as $field) {
            foreach ($roles[$field] ?? [] as $code) {
                $roleRows[] = "('$field',".$this->literal($code).')';
            }
        }
        $sql = file_get_contents(__DIR__.'/../../resources/sql/opd-report-metrics.sql');
        if ($sql === false) throw new \RuntimeException('Missing OPD metrics query');
        return strtr($sql, [
            '/* APPOINTMENT_COLUMN */' => $this->literal($this->identifier($config['appointment_department_column'] ?? 'depcode')),
            '/* APPOINTMENTS_AVAILABLE */' => $available['appointments'] ? 'true' : 'false',
            '/* CANCELLATION_DEPARTMENTS_AVAILABLE */' => $canMapCancellations ? 'true' : 'false',
            '/* CANCELLATION_SOURCE */' => $cancellations,
            '/* CANCELLATION_FIRST_DEPARTMENT */' => $firstDepartment,
            '/* NOT_FOUND_DIAGNOSES */' => $this->list($config['not_found_diagnoses'] ?? ['Z532'], true),
            '/* DOCTOR_DEPARTMENTS */' => $this->list($config['doctor_departments'] ?? ['009']),
            '/* HOME_DEPARTMENTS */' => $this->list($config['home_departments'] ?? ['999']),
            '/* SERVICE_SOURCE */' => $service,
            '/* RIGHTS_SOURCE */' => $rights,
            '/* SERVICE_ROLES */' => $roleRows ? 'VALUES '.implode(',', $roleRows) : 'SELECT NULL::text,NULL::text WHERE FALSE',
        ]);
    }

    private function identifier(string $value): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $value)) throw new \InvalidArgumentException('Invalid report column');
        return $value;
    }

    private function literal($value): string
    {
        $value = trim((string)$value);
        if (!preg_match('/^[A-Za-z0-9_.-]+$/D', $value)) throw new \InvalidArgumentException('Invalid report code');
        return "'".$value."'";
    }

    private function list(array $values, bool $diagnoses = false): string
    {
        return $values ? implode(',', array_map(fn($v) => $this->literal($diagnoses ? str_replace('.', '', strtoupper(trim($v))) : $v), $values)) : 'NULL';
    }
}
