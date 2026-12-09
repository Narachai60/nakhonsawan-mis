<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CmiDashboard
{
    public function get(int $year, CmiSource $source): array
    {
        $code = (string) config('cmi.hospital_code', '11220');
        if (!preg_match('/^\d{5}$/D', $code)) throw new RuntimeException('Invalid CMI hospital configuration.');
        $key = 'cmi_v1_'.$code.'_'.$year;
        if ($fresh = Cache::get($key)) return $this->decorate($fresh, 'cached');
        $last = $this->readSnapshot($code, $year);
        if (Cache::has($key.'_retry')) {
            if ($last) return $this->decorate($last, 'stale');
            throw new RuntimeException('CMI retry cooldown.');
        }
        $lock = Cache::lock($key.'_lock', 75);
        if (!$lock->get()) {
            if ($last) return $this->decorate($last, 'stale');
            throw new RuntimeException('CMI snapshot is being refreshed.');
        }
        try {
            if ($fresh = Cache::get($key)) return $this->decorate($fresh, 'cached');
            try {
                $snapshot = $source->fetch($year);
                $snapshot['source']['fetched_at'] = CarbonImmutable::now('Asia/Bangkok')->toIso8601String();
                $snapshot['source']['cache_seconds'] = (int) config('cmi.cache_seconds', 1800);
                $snapshot['schema_version'] = 1;
                $this->writeSnapshot($code, $year, $snapshot);
                Cache::put($key, $snapshot, (int) config('cmi.cache_seconds', 1800));
                Cache::forget($key.'_retry');
                return $this->decorate($snapshot, 'fresh');
            } catch (\Throwable $e) {
                // Source markup, session cookies and CSRF tokens must never reach logs or the public response.
                Log::warning('CMI report refresh failed.', ['exception' => get_class($e), 'fiscal_year' => $year]);
                Cache::put($key.'_retry', true, (int) config('cmi.retry_seconds', 300));
                if ($last) return $this->decorate($last, 'stale');
                throw new RuntimeException('CMI report unavailable.');
            }
        } finally {
            $lock->release();
        }
    }

    private function decorate(array $snapshot, string $state): array
    {
        return ['ok' => true, 'freshness' => ['state' => $state, 'retry_seconds' => (int) config('cmi.retry_seconds', 300)], 'data' => $snapshot];
    }

    private function path(string $code, int $year): string
    {
        return storage_path('app/cmi/snapshots/'.$code.'_'.$year.'.json');
    }

    private function readSnapshot(string $code, int $year): ?array
    {
        $path = $this->path($code, $year);
        if (!is_file($path) || filesize($path) > 512 * 1024) return null;
        try {
            $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            if (($data['schema_version'] ?? null) !== 1 || ($data['hospital']['code'] ?? null) !== $code
                || ($data['fiscal_year'] ?? null) !== $year || !isset($data['source']['fetched_at'], $data['months'])) return null;
            return $data;
        } catch (\Throwable $e) { return null; }
    }

    private function writeSnapshot(string $code, int $year, array $snapshot): void
    {
        $path = $this->path($code, $year);
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) throw new RuntimeException('CMI snapshot storage unavailable.');
        $tmp = tempnam($directory, 'cmi_');
        if ($tmp === false) throw new RuntimeException('CMI snapshot storage unavailable.');
        try {
            $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (file_put_contents($tmp, $json, LOCK_EX) !== strlen($json) || !rename($tmp, $path)) throw new RuntimeException('Cannot persist CMI snapshot.');
        } finally {
            if (is_file($tmp)) unlink($tmp);
        }
    }
}
