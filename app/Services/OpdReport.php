<?php

namespace App\Services;

class OpdReport
{
    public const DEPARTMENTS = [
        '031' => 'แผนกผู้ป่วยนอก', '024' => 'คลินิกไตเรื้อรัง',
        '026' => 'คลินิกหอบหืด/ถุงลมโป่งพอง', '027' => 'คลินิกความดันโลหิตสูง',
        '038' => 'คลินิกเบาหวาน', '041' => 'คลินิกตับอักเสบ(รักษ์ตับ)', '042' => 'แพทย์ทางไกล',
    ];

    public function sql(bool $queueAvailable = true, array $schema = [], array $config = []): string
    {
        $queueSql = $queueAvailable ? $this->queueSql() : "queue_events AS (SELECT NULL::text AS vn, NULL::text AS depcode, NULL::timestamp AS queued, NULL::timestamp AS accepted, NULL::timestamp AS finished, NULL::text AS tx_status WHERE FALSE)";
        $sql = file_get_contents(__DIR__.'/../../resources/sql/opd-report.sql');
        if ($sql === false) throw new \RuntimeException('Missing OPD report query');
        $metrics = new OpdReportMetrics();
        return str_replace(['/* QUEUE_CTES */', '/* METRIC_CTES */', '/* VISIT_FIELDS */'], [$queueSql, $metrics->sql($schema, $config), $metrics->visitFields($config)], $sql);
    }

    private function queueSql(): string
    {
        // Parse native timestamp or exported D/M/Y strings without relying on PostgreSQL DateStyle.
        // Invalid/missing timestamps remain NULL; stored wait_second is not a substitute for verified endpoints.
        return <<<'SQL'
queue_source AS MATERIALIZED (
    SELECT q.* FROM opd_dep_queue q JOIN base b ON b.vn = q.vn
), queue_parts AS (
    SELECT q.opd_dep_queue_id AS id, t.kind,
      CASE WHEN t.val ~ '^\d{4}-\d{2}-\d{2}[ T]' THEN substring(t.val,1,10)
           WHEN t.val ~ '^\d{1,2}/\d{1,2}/\d{4} ' THEN
             split_part(split_part(t.val,' ',1),'/',3)||'-'||lpad(split_part(t.val,'/',2),2,'0')||'-'||lpad(split_part(t.val,'/',1),2,'0') END AS ds,
      substring(t.val FROM '[ T]([0-9]{1,2}:[0-9]{2}:[0-9]{2})') AS ts
    FROM queue_source q CROSS JOIN LATERAL (VALUES
      ('queued',trim(q.queue_datetime::text)),('accepted',trim(q.accept_datetime::text)),('finished',trim(q.finish_datetime::text))
    ) t(kind,val)
), queue_dates AS (
    SELECT *, CASE WHEN ds ~ '^[12][0-9]{3}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$'
      THEN make_date(substring(ds,1,4)::int,substring(ds,6,2)::int,1) END AS month_start FROM queue_parts
), queue_times AS (
    SELECT id,kind, CASE WHEN month_start IS NOT NULL
      AND substring(ds,9,2)::int <= extract(day FROM month_start + interval '1 month - 1 day')
      AND ts ~ '^([01]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$'
      THEN month_start + (substring(ds,9,2)::int - 1) + ts::time END AS at FROM queue_dates
), queue_pivot AS (
    SELECT id, max(at) FILTER(WHERE kind='queued') AS queued,
      max(at) FILTER(WHERE kind='accepted') AS accepted, max(at) FILTER(WHERE kind='finished') AS finished
    FROM queue_times GROUP BY id
), queue_events AS (
    SELECT q.vn, lpad(trim(q.depcode::text),3,'0') AS depcode, p.queued,p.accepted,p.finished,q.tx_status::text
    FROM queue_source q JOIN queue_pivot p ON p.id=q.opd_dep_queue_id
)
SQL;
    }
}
