<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

class VisitMapSnapshot
{
    public function normalize(array $rows, DateTimeImmutable $now, string $secret, string $semantics): array
    {
        $visits = [];
        $intervals = [];
        $waitSamples = [];
        $waitingSamples = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $vn = trim((string) ($row['vn'] ?? ''));
            if ($vn === '' || isset($visits[$vn])) continue;
            $date = (string) $row['visit_date'];
            $opened = $this->timestamp($date, $row['visit_time'] ?? null);
            $rawEvents = is_string($row['events'] ?? null) ? json_decode($row['events'], true) : ($row['events'] ?? []);
            $events = [];
            foreach ($rawEvents ?: [] as $event) {
                $code = trim((string) ($event['department'] ?? ''));
                if ($code === '') continue;
                $code = str_pad($code, 3, '0', STR_PAD_LEFT);
                $at = $this->timestamp($date, $event['time'] ?? null);
                // Preserve the existing service_time date-rollover interpretation.
                if ($at && $opened && $at < $opened) $at = $at->modify('+1 day');
                if (!$at || $at > $now) continue;
                $key = $code . '|' . $at->format('c');
                $events[$key] = ['department_code' => $code, 'department_name' => $event['name'] ?? $code, 'recorded_at' => $at->format('c')];
            }
            usort($events, static fn ($a, $b) => strcmp($a['recorded_at'], $b['recorded_at']));
            $previousTime = $opened;
            $previousDepartment = null;
            foreach ($events as &$event) {
                $at = new DateTimeImmutable($event['recorded_at']);
                $minutes = $previousTime && $at >= $previousTime && $event['department_code'] !== $previousDepartment
                    ? round(($at->getTimestamp() - $previousTime->getTimestamp()) / 60, 1) : null;
                $event['interval_minutes'] = $minutes;
                if ($minutes !== null) $intervals[$event['department_code']][] = $minutes;
                $previousTime = $at;
                $previousDepartment = $event['department_code'];
            }
            unset($event);
            $department = str_pad(trim((string) ($row['department_code'] ?? '')), 3, '0', STR_PAD_LEFT);
            $rawQueues = is_string($row['queue_entries'] ?? null) ? json_decode($row['queue_entries'], true) : ($row['queue_entries'] ?? []);
            $queues = [];
            foreach ($rawQueues ?: [] as $q) {
                $queued = $this->dateTime($q['queued_at'] ?? null);
                $accepted = $this->dateTime($q['accepted_at'] ?? null);
                $finished = $this->dateTime($q['finished_at'] ?? null);
                // Invalid/future/out-of-order timestamps remain unknown, never zero minutes.
                if (!$queued || $queued > $now) continue;
                if ($accepted && ($accepted < $queued || $accepted > $now)) $accepted = null;
                if ($finished && ($finished < ($accepted ?: $queued) || $finished > $now)) $finished = null;
                $code = str_pad(trim((string) ($q['department'] ?? '')), 3, '0', STR_PAD_LEFT);
                $state = $finished ? 'completed' : ($accepted ? 'in_service' : ((string) ($q['tx_status'] ?? '') === 'W' ? 'waiting' : 'unknown'));
                $wait = $accepted ? round(($accepted->getTimestamp() - $queued->getTimestamp()) / 60, 1) : null;
                $waiting = $state === 'waiting' ? round(($now->getTimestamp() - $queued->getTimestamp()) / 60, 1) : null;
                if ($wait !== null) $waitSamples[$code][] = $wait;
                $queues[] = [
                    'source_id' => (int) ($q['id'] ?? 0),
                    'department_code' => $code, 'department_name' => $q['name'] ?? $code,
                    'queue_no' => isset($q['queue_no']) && trim((string) $q['queue_no']) !== '' ? (string) $q['queue_no'] : null,
                    'queued_at' => $queued->format('c'), 'accepted_at' => $accepted ? $accepted->format('c') : null,
                    'finished_at' => $finished ? $finished->format('c') : null,
                    'status' => $state, 'wait_minutes' => $wait, 'waiting_minutes' => $waiting,
                    'service_minutes' => $accepted ? round((($finished ?: $now)->getTimestamp() - $accepted->getTimestamp()) / 60, 1) : null,
                ];
            }
            usort($queues, static fn ($a, $b) => strcmp($a['queued_at'], $b['queued_at']) ?: ($a['source_id'] <=> $b['source_id']));
            $currentQueue = null;
            foreach ($queues as $q) if ($q['department_code'] === $department) $currentQueue = $q;
            if ($currentQueue && $currentQueue['waiting_minutes'] !== null) $waitingSamples[$department][] = $currentQueue['waiting_minutes'];
            foreach ($queues as &$q) unset($q['source_id']);
            unset($q);
            $latest = $events ? $events[count($events) - 1] : null;
            $entered = $semantics === 'arrival' && $latest && $latest['department_code'] === $department
                ? new DateTimeImmutable($latest['recorded_at']) : null;
            $elapsed = $entered ? round(($now->getTimestamp() - $entered->getTimestamp()) / 60, 1) : null;
            $visits[$vn] = [
                'id' => hash_hmac('sha256', $date . '|' . $vn, $secret),
                'queue_no' => $currentQueue['queue_no'] ?? null,
                'department_code' => $department,
                'department_name' => $row['department_name'] ?? $department,
                'opened_at' => $opened && $opened <= $now ? $opened->format('c') : null,
                'entered_at' => $entered ? $entered->format('c') : null,
                'elapsed_minutes' => $elapsed,
                'wait_minutes' => $currentQueue['wait_minutes'] ?? null,
                'waiting_minutes' => $currentQueue['waiting_minutes'] ?? null,
                'service_minutes' => $currentQueue['service_minutes'] ?? null,
                'queued_at' => $currentQueue['queued_at'] ?? null,
                'accepted_at' => $currentQueue['accepted_at'] ?? null,
                'finished_at' => $currentQueue['finished_at'] ?? null,
                'status' => $department === '046' ? 'returned_home' : ($currentQueue['status'] ?? 'at_department'),
                'queue_entries' => $queues,
                'events' => array_values($events),
            ];
        }
        $items = [];
        foreach ($visits as $visit) {
            $code = $visit['department_code'];
            if (!isset($items[$code])) $items[$code] = ['code' => $code, 'name' => $visit['department_name'], 'count' => 0, 'elapsed_sum' => 0, 'elapsed_sample_count' => 0, 'avg_wait_minutes' => null];
            $items[$code]['count']++;
            if ($visit['elapsed_minutes'] !== null) {
                $items[$code]['elapsed_sum'] += $visit['elapsed_minutes'];
                $items[$code]['elapsed_sample_count']++;
            }
        }
        foreach ($items as &$item) {
            $samples = $intervals[$item['code']] ?? [];
            $waits = $waitSamples[$item['code']] ?? [];
            $waiting = $waitingSamples[$item['code']] ?? [];
            $item['avg_wait_minutes'] = $waits ? round(array_sum($waits) / count($waits), 1) : null;
            $item['wait_sample_count'] = count($waits);
            $item['avg_waiting_minutes'] = $waiting ? round(array_sum($waiting) / count($waiting), 1) : null;
            $item['waiting_sample_count'] = count($waiting);
            $item['avg_interval_minutes'] = $samples ? round(array_sum($samples) / count($samples), 1) : null;
            $item['interval_sample_count'] = count($samples);
            $item['avg_elapsed_minutes'] = $item['elapsed_sample_count'] ? round($item['elapsed_sum'] / $item['elapsed_sample_count'], 1) : null;
            unset($item['elapsed_sum']);
        }
        unset($item);
        return ['visits' => array_values($visits), 'items' => array_values($items)];
    }

    private function timestamp(string $date, $value): ?DateTimeImmutable
    {
        if (!preg_match('/(?:^|[T\s])([0-2]?\d:[0-5]\d:[0-5]\d)(?:\D|$)/', (string) $value, $match)) return null;
        $clock = $match[1];
        if ((int) explode(':', $clock)[0] > 23) return null;
        $result = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date . ' ' . $clock, new DateTimeZone('Asia/Bangkok'));
        $errors = DateTimeImmutable::getLastErrors();
        return $result && (!$errors || (!$errors['warning_count'] && !$errors['error_count'])) ? $result : null;
    }

    private function dateTime($value): ?DateTimeImmutable
    {
        $value = trim((string) $value);
        if ($value === '') return null;
        foreach (['!Y-m-d H:i:s.uP', '!Y-m-d H:i:sP', '!Y-m-d H:i:s.u', '!Y-m-d H:i:s', '!d/m/Y H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone('Asia/Bangkok'));
            $errors = DateTimeImmutable::getLastErrors();
            if ($date && (!$errors || (!$errors['warning_count'] && !$errors['error_count']))) return $date->setTimezone(new DateTimeZone('Asia/Bangkok'));
        }
        return null;
    }
}
