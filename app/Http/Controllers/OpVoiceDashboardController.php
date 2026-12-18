<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

class OpVoiceDashboardController extends Controller
{
    /**
     * หน้า Dashboard OP VOICE
     *
     * Laravel จะเรียก API ต้นทางแบบ Server-to-Server
     * API Key จะไม่ถูกส่งไปที่ Browser
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'refresh' => ['nullable', 'boolean'],
        ]);

        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;

        if ($from !== null && $to !== null && $from > $to) {
            throw ValidationException::withMessages([
                'to' => 'วันที่สิ้นสุดต้องไม่น้อยกว่าวันที่เริ่มต้น',
            ]);
        }

        $filters = array_filter([
            'from' => $from,
            'to' => $to,
        ], static function ($value): bool {
            return $value !== null && $value !== '';
        });

        /*
         * Cache แยกตามช่วงวันที่ที่ผู้ใช้เลือก
         */
        $cacheKey = 'op_voice:dashboard:' . sha1(
            json_encode($filters, JSON_UNESCAPED_UNICODE)
        );

        /*
         * เก็บผลสำเร็จล่าสุดไว้ เผื่อ API ต้นทางล่ม
         */
        $lastSuccessKey = $cacheKey . ':last_success';

        $cacheTtlSeconds = max(
            30,
            (int) config('op_voice.cache_ttl_seconds', 120)
        );

        $fallbackTtlSeconds = max(
            $cacheTtlSeconds,
            (int) config('op_voice.fallback_ttl_seconds', 86400)
        );

        $forceRefresh = $request->boolean('refresh');

        if ($forceRefresh && Cache::add($cacheKey . ':refresh_cd', 1, 15)) {
            Cache::forget($cacheKey);
        }

        $apiPayload = null;
        $apiError = null;
        $usedStaleFallback = false;

        try {
            $apiPayload = Cache::remember(
                $cacheKey,
                now()->addSeconds($cacheTtlSeconds),
                function () use ($filters): array {
                    return $this->fetchOpVoiceApi($filters);
                }
            );

            /*
             * บันทึกผลสำเร็จล่าสุดไว้ใช้กรณี API ต้นทางมีปัญหา
             */
            Cache::put(
                $lastSuccessKey,
                $apiPayload,
                now()->addSeconds($fallbackTtlSeconds)
            );
        } catch (Throwable $exception) {
            report($exception);

            $fallbackPayload = Cache::get($lastSuccessKey);

            if (is_array($fallbackPayload)) {
                $apiPayload = $fallbackPayload;
                $usedStaleFallback = true;

                $apiError = 'ขณะนี้เชื่อมต่อแหล่งข้อมูล OP VOICE ไม่สำเร็จ '
                    . 'จึงแสดงข้อมูลล่าสุดที่มีในระบบ';
            } else {
                $apiPayload = $this->emptyPayload();

                $apiError = 'ไม่สามารถเชื่อมต่อแหล่งข้อมูล OP VOICE ได้ในขณะนี้';
            }
        }

        $dashboard = data_get(
            $apiPayload,
            'data',
            $this->emptyDashboardData()
        );

        $sourceMeta = data_get($apiPayload, 'meta', []);

        $sourceGeneratedAt = $this->formatSourceDate(
            data_get($sourceMeta, 'generated_at')
        );

        return view('opd.op-voice', [
            'dashboard' => $dashboard,
            'sourceMeta' => $sourceMeta,
            'sourceGeneratedAt' => $sourceGeneratedAt,
            'apiAvailable' => data_get($apiPayload, 'ok', false) === true,
            'apiError' => $apiError,
            'usedStaleFallback' => $usedStaleFallback,
            'filters' => [
                'from' => $from,
                'to' => $to,
            ],
            'pageTitle' => 'OP VOICE Dashboard',
        ]);
    }

    /**
     * เรียก API OP VOICE จาก Server ต้นทาง
     *
     * @param array<string, string> $filters
     * @return array<string, mixed>
     */
    private function fetchOpVoiceApi(array $filters): array
    {
        if (!config('op_voice.enabled', true)) {
            throw new \RuntimeException(
                'OP VOICE API ถูกปิดใช้งานจาก config/op_voice.php'
            );
        }

        $url = trim((string) config('op_voice.api_url'));
        $apiKey = trim((string) config('op_voice.api_key'));

        if ($url === '' || $apiKey === '') {
            throw new \RuntimeException(
                'ยังไม่ได้ตั้งค่า OP_VOICE_API_URL หรือ OP_VOICE_API_KEY ในไฟล์ .env'
            );
        }

        $parsedUrl = parse_url($url);
        $scheme = strtolower((string) ($parsedUrl['scheme'] ?? ''));
        $host = strtolower((string) ($parsedUrl['host'] ?? ''));
        if (!in_array($scheme, ['https', 'http'], true) || $host === '') {
            throw new \RuntimeException('รูปแบบ OP_VOICE_API_URL ไม่ถูกต้อง');
        }

        /** @var Response $response */
        $response = Http::withOptions([
                'allow_redirects' => false,
                'verify' => true,
            ])
            ->acceptJson()
            ->withHeaders([
                'X-OPVOICE-API-KEY' => $apiKey,
                'User-Agent' => 'MISP-OP-VOICE-Dashboard/1.0',
            ])
            ->connectTimeout(
                (int) config('op_voice.connect_timeout_seconds', 8)
            )
            ->timeout(
                (int) config('op_voice.timeout_seconds', 20)
            )
            ->retry(
                2,
                250,
                static function (Throwable $exception): bool {
                    return $exception instanceof ConnectionException;
                }
            )
            ->get($url, $filters);

        if (!$response->successful()) {
            throw new \RuntimeException(
                'OP VOICE API ตอบกลับ HTTP ' . $response->status()
            );
        }

        if (strlen($response->body()) > 2 * 1024 * 1024) {
            throw new \RuntimeException(
                'ขนาดข้อมูลตอบกลับจาก OP VOICE API เกินขีดจำกัดที่อนุญาต (2 MB)'
            );
        }

        $payload = $response->json();

        if (!is_array($payload)) {
            throw new \RuntimeException(
                'OP VOICE API ส่งข้อมูลที่ไม่ใช่ JSON'
            );
        }

        if (($payload['ok'] ?? false) !== true || !isset($payload['data']) || !is_array($payload['data'])) {
            $safeUpstreamMsg = preg_replace('/[\r\n\t]+/', ' ', mb_substr((string) ($payload['message'] ?? 'OP VOICE API รายงานข้อผิดพลาด'), 0, 160));
            throw new \RuntimeException($safeUpstreamMsg);
        }

        return $payload;
    }

    /**
     * แปลงเวลาจาก API ต้นทางเป็นเวลาไทยตาม config ของ Laravel
     */
    private function formatSourceDate(?string $sourceGeneratedAt): ?string
    {
        if ($sourceGeneratedAt === null || trim($sourceGeneratedAt) === '') {
            return null;
        }

        try {
            return Carbon::parse($sourceGeneratedAt)
                ->timezone(config('app.timezone', 'Asia/Bangkok'))
                ->format('d/m/Y H:i');
        } catch (Throwable) {
            return $sourceGeneratedAt;
        }
    }

    /**
     * ข้อมูลเปล่าสำหรับใช้เมื่อ API ต้นทางเชื่อมต่อไม่ได้
     *
     * @return array<string, mixed>
     */
    private function emptyPayload(): array
    {
        return [
            'ok' => false,
            'meta' => [],
            'data' => $this->emptyDashboardData(),
        ];
    }

    /**
     * โครงสร้างข้อมูลเปล่าที่ตรงกับ API OP VOICE
     *
     * @return array<string, mixed>
     */
    private function emptyDashboardData(): array
    {
        return [
            'summary' => [
                'total_responses' => 0,
                'today_responses' => 0,
                'this_week_responses' => 0,
                'average_q25' => null,
                'average_wait_minutes' => null,
            ],

            'demographics' => [
                'gender' => [
                    'labels' => ['ชาย', 'หญิง'],
                    'data' => [0, 0],
                    'total' => 0,
                ],

                'age' => [
                    'labels' => [],
                    'data' => [],
                    'total' => 0,
                ],

                'education' => [
                    'labels' => [],
                    'data' => [],
                    'total' => 0,
                ],

                'payment' => [
                    'labels' => [],
                    'data' => [],
                    'total' => 0,
                ],
            ],

            'visit' => [
                'reasons_q6' => [
                    'labels' => [],
                    'data' => [],
                    'total_selected' => 0,
                ],

                'q7' => [
                    'labels' => [],
                    'data' => [],
                    'total' => 0,
                ],

                'q8' => [
                    'labels' => [],
                    'data' => [],
                    'total' => 0,
                ],

                'q9' => [
                    'labels' => [],
                    'data' => [],
                    'total' => 0,
                ],

                'q10' => [
                    'labels' => [],
                    'data' => [],
                    'total' => 0,
                ],

                'wait_time_q30' => [
                    'labels' => [],
                    'data' => [],
                    'total' => 0,
                    'average_minutes' => null,
                ],
            ],

            'satisfaction' => [
                'items' => [],
                'levels' => [],
                'total_answers' => 0,

                'group_average' => [
                    'doctor' => null,
                    'nurse' => null,
                    'staff' => null,
                    'overall' => null,
                ],
            ],

            'opinions' => [
                'q26' => [
                    'labels' => [],
                    'data' => [],
                    'total' => 0,
                ],

                'q27' => [
                    'labels' => [],
                    'data' => [],
                    'total' => 0,
                ],
            ],

            'trends' => [
                'daily_q25_last_7_days' => [
                    'labels' => [],
                    'data' => [],
                ],

                'monthly_q25_last_6_months' => [
                    'labels' => [],
                    'data' => [],
                ],
            ],
        ];
    }
}