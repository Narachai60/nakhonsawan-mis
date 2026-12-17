<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class QueueFlowGeminiService
{
    private array $config;

    public function __construct(?array $config = null)
    {
        if (is_array($config)) {
            $this->config = $config;
        } elseif (function_exists('config')) {
            $this->config = (array) config('queue_flow.gemini', []);
        } else {
            $this->config = [];
        }
    }

    public function isConfigured(): bool
    {
        return trim((string) ($this->config['api_key'] ?? '')) !== '';
    }

    public function getConfiguredModel(): string
    {
        $model = trim((string) ($this->config['model'] ?? 'gemini-3.8-flash'));

        return $model !== '' ? $model : 'gemini-3.8-flash';
    }

    /**
     * Build a strictly PDPA-safe (Zero-PII) aggregate summary context from a /queue-flow report.
     * Never includes HN, VN, CID, patient name, or individual visit rows.
     */
    public function buildSafeSummaryContext(array $report): array
    {
        $filters = (array) ($report['filters'] ?? []);
        $summary = (array) ($report['summary'] ?? []);
        $dq = (array) ($report['data_quality'] ?? []);
        $lab = (array) ($report['lab_detail'] ?? []);

        $bottlenecks = [];
        foreach (array_slice((array) ($report['bottlenecks'] ?? []), 0, 8) as $b) {
            $bottlenecks[] = [
                'label' => $b['label'] ?? $b['stage'] ?? '-',
                'avg_min' => $b['avg_min'] ?? null,
                'median_min' => $b['median_min'] ?? null,
                'p90_min' => $b['p90_min'] ?? null,
                'count' => $b['count'] ?? 0,
                'severity' => $b['severity'] ?? 'neutral',
            ];
        }

        $stages = [];
        foreach ((array) ($report['stages'] ?? []) as $st) {
            $stages[] = [
                'label' => $st['label'] ?? $st['key'] ?? '-',
                'count' => $st['count'] ?? 0,
                'avg_min' => $st['avg_min'] ?? null,
                'median_min' => $st['median_min'] ?? null,
                'p90_min' => $st['p90_min'] ?? null,
            ];
        }

        $cohorts = [];
        foreach ((array) ($report['cohort_matrix'] ?? []) as $co) {
            $cohorts[] = [
                'label' => $co['label'] ?? $co['key'] ?? '-',
                'visit_count' => $co['visit_count'] ?? 0,
                'valid_visits' => $co['valid_visits'] ?? 0,
                'pass_120_pct' => $co['pass_120_pct'] ?? null,
                'avg_total_min' => $co['avg_total_min'] ?? null,
                'median_total_min' => $co['median_total_min'] ?? null,
                'wait_screen_min' => $co['wait_screen_min'] ?? null,
                'wait_doctor_min' => $co['wait_doctor_min'] ?? null,
                'pharmacy_min' => $co['pharmacy_min'] ?? null,
                'top_bottleneck' => $co['top_bottleneck'] ?? '-',
            ];
        }

        $timePeriods = [];
        foreach ((array) ($report['time_periods'] ?? []) as $tp) {
            $timePeriods[] = [
                'label' => $tp['label'] ?? $tp['key'] ?? '-',
                'visit_count' => $tp['visit_count'] ?? 0,
                'valid_visits' => $tp['valid_visits'] ?? 0,
                'pass_120_pct' => $tp['pass_120_pct'] ?? null,
                'avg_total_min' => $tp['avg_total_min'] ?? null,
                'median_total_min' => $tp['median_total_min'] ?? null,
            ];
        }

        $departments = [];
        foreach (array_slice((array) ($report['departments'] ?? []), 0, 10) as $d) {
            $departments[] = [
                'depcode' => $d['depcode'] ?? '',
                'department' => $d['department'] ?? '',
                'visit_count' => $d['visit_count'] ?? 0,
                'avg_service_min' => $d['avg_service_min'] ?? null,
                'avg_wait_in_min' => $d['avg_wait_in_min'] ?? null,
                'avg_total_visit_min' => $d['avg_total_visit_min'] ?? null,
                'peak_slot' => $d['peak_slot'] ?? '-',
            ];
        }

        $mindmapNodes = [];
        foreach ((array) (($report['mindmap'] ?? [])['nodes'] ?? []) as $nd) {
            $subs = [];
            foreach (array_slice((array) ($nd['sub_items'] ?? []), 0, 6) as $sb) {
                $subs[] = [
                    'name' => $sb['name'] ?? '',
                    'type_label' => $sb['type_label'] ?? '',
                    'visit_count' => $sb['visit_count'] ?? 0,
                    'avg_wait_in_min' => $sb['avg_wait_in_min'] ?? null,
                    'avg_service_min' => $sb['avg_service_min'] ?? null,
                ];
            }
            $mindmapNodes[] = [
                'id' => $nd['id'] ?? '',
                'label' => $nd['label'] ?? '',
                'visit_count' => $nd['visit_count'] ?? 0,
                'avg_wait_in_min' => $nd['avg_wait_in_min'] ?? null,
                'avg_service_min' => $nd['avg_service_min'] ?? null,
                'peak_slot' => $nd['peak_slot'] ?? '-',
                'severity' => $nd['severity'] ?? 'neutral',
                'sub_items' => $subs,
            ];
        }

        $densitySlots = (array) (($report['density'] ?? [])['slots'] ?? []);
        $hospitalWave = (array) (($report['density'] ?? [])['hospital_wave'] ?? []);
        $wavePairs = [];
        foreach ($densitySlots as $idx => $slot) {
            $cnt = (int) ($hospitalWave[$idx] ?? 0);
            if ($cnt > 0) {
                $wavePairs[] = ['slot' => $slot, 'visits' => $cnt];
            }
        }

        return [
            'filters' => [
                'start_date' => $filters['start_date'] ?? '',
                'end_date' => $filters['end_date'] ?? '',
                'time_window' => $filters['time_window'] ?? 'all',
                'day_type' => $filters['day_type'] ?? 'all',
                'visit_group' => $filters['visit_group'] ?? 'all',
                'lab_filter' => $filters['lab_filter'] ?? 'all',
                'depcode' => $filters['depcode'] ?? 'all',
                'exclude_one_stop' => (bool) ($filters['exclude_one_stop'] ?? true),
                'exclude_annual_blood' => (bool) ($filters['exclude_annual_blood'] ?? true),
                'exclude_abnormal' => (bool) ($filters['exclude_abnormal'] ?? true),
                'exclude_lunch_break' => (bool) ($filters['exclude_lunch_break'] ?? true),
                'only_lunch_break' => (bool) ($filters['only_lunch_break'] ?? false),
                'exclude_retroactive' => (bool) ($filters['exclude_retroactive'] ?? true),
                'include_outliers' => (bool) ($filters['include_outliers'] ?? false),
            ],
            'summary' => [
                'visit_count' => $summary['visit_count'] ?? 0,
                'valid_timed_visits' => $summary['valid_timed_visits'] ?? 0,
                'lab_visit_count' => $summary['lab_visit_count'] ?? 0,
                'xray_visit_count' => $summary['xray_visit_count'] ?? 0,
                'target_total_min' => $summary['target_total_min'] ?? 120,
                'within_120_pct' => $summary['within_120_pct'] ?? 0,
                'within_120_count' => $summary['within_120_count'] ?? 0,
                'over_120_count' => $summary['over_120_count'] ?? 0,
                'avg_total_min' => $summary['avg_total_min'] ?? 0,
                'median_total_min' => $summary['median_total_min'] ?? 0,
                'p90_total_min' => $summary['p90_total_min'] ?? 0,
                'peak_slot' => $summary['peak_slot'] ?? null,
                'reconciliation' => $summary['reconciliation'] ?? [],
            ],
            'data_quality' => [
                'overall_pct' => $dq['overall_pct'] ?? null,
                'meets_standard' => $dq['meets_standard'] ?? null,
            ],
            'lab_detail' => [
                'visit_count' => $lab['visit_count'] ?? 0,
                'wait_receive_avg_min' => $lab['wait_receive']['avg_min'] ?? null,
                'process_report_avg_min' => $lab['process_report']['avg_min'] ?? null,
                'total_turnaround_avg_min' => $lab['total_turnaround']['avg_min'] ?? null,
            ],
            'bottlenecks' => $bottlenecks,
            'stages' => $stages,
            'cohort_matrix' => $cohorts,
            'time_periods' => $timePeriods,
            'top_departments' => $departments,
            'mindmap_nodes' => $mindmapNodes,
            'hospital_wave_by_slot' => $wavePairs,
        ];
    }

    /**
     * Build Thai hospital-operations prompt for Google Gemini.
     */
    public function buildPrompt(array $safeContext, string $question = ''): string
    {
        $json = json_encode($safeContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $userQuestion = trim($question);

        $focusBlock = $userQuestion !== ''
            ? "คำถามเฉพาะที่ผู้ใช้งานต้องการให้ช่วยวิเคราะห์:\n\"{$userQuestion}\"\n\nให้ตอบคำถามนี้โดยตรงและเจาะลึกด้วยตัวเลขจริงจากข้อมูลด้านล่างเป็นหลัก แล้วค่อยสรุปข้อเสนอแนะเชิงปฏิบัติที่ทำได้จริง"
            : "ให้วิเคราะห์ภาพรวมทั้งหน้าอย่างกระชับ ชัดเจน และตรงประเด็นตามโครงสร้าง 4 หัวข้อนี้:\n"
                . "### 1. สรุปภาพรวมสถานการณ์ (เทียบเกณฑ์ สธ. ≤ 120 นาที)\n"
                . "### 2. วิเคราะห์สาเหตุหลักและคอขวด (Root Cause Analysis)\n"
                . "- เปรียบเทียบผลกระทบระหว่าง ปริมาณคนไข้ทะลักช่วงเวลาพีค vs รอผลแลป vs คอขวดซักประวัติ/ห้องตรวจ/ห้องยา vs เคสติดพักเที่ยง (12:00–13:00)\n"
                . "### 3. จุดบริการและช่วงเวลาที่ต้องเร่งแก้ไขก่อน\n"
                . "### 4. ข้อเสนอแนะเชิงปฏิบัติ (Action Plan) ที่ทำได้จริงในโรงพยาบาล";

        return <<<PROMPT
คุณคือผู้เชี่ยวชาญด้านการบริหารจัดการระบบบริการผู้ป่วยนอก (OPD Operations & Lean Healthcare) ของโรงพยาบาลสังกัดกระทรวงสาธารณสุข ประเทศไทย
หน้าที่ของคุณคือวิเคราะห์ข้อมูลระยะเวลารอคอยผู้ป่วยนอก (นโยบายของขวัญปีใหม่ 2570 เป้าหมายเริ่มกิจกรรมถึงกลับบ้านไม่เกิน 120 นาที) จากข้อมูลสรุปเชิงสถิติ (Zero-PII) ของระบบ HOSxP XE v4 ด้านล่างนี้

กติกาสำคัญ:
- ใช้ภาษาไทยที่สุภาพ กระชับ ชัดเจน อ่านง่าย เหมาะสำหรับหัวหน้าพยาบาล แพทย์ เภสัชกร และผู้อำนวยการโรงพยาบาล (ไม่ต้องขึ้นต้นคำว่า "เรียน ผู้อำนวยการ..." ให้เข้าประเด็นหัวข้อวิเคราะห์ทันที)
- อ้างอิงตัวเลขจริงจากข้อมูล JSON เท่านั้น ห้ามแต่งตัวเลขขึ้นเอง หากจุดใดไม่มีข้อมูล (เช่น จุดหลังพบแพทย์ 008 = 0 ราย) ให้ระบุตามจริง
- หาก filters.only_lunch_break = true แปลว่าข้อมูลนี้เป็น "เฉพาะคนไข้ที่ติดพักเที่ยง 12:00–13:00" ให้เน้นวิเคราะห์ว่าทำไมกลุ่มนี้ถึงติดเที่ยง (มาสายหลัง 11:00 / รอผลแลป / คิวซักประวัติหรือห้องตรวจหนาแน่น / รอยาข้ามเที่ยง)
- หาก filters.include_outliers = true หรือปิดตัวกรองมาตรฐาน ให้เตือนสั้น ๆ ว่าอาจมีเคสผิดปกติ/บันทึกย้อนหลังปนอยู่
- อธิบายให้ครบถ้วนทุกประเด็นสำคัญ ใช้หัวข้อ `###` แบ่งส่วนชัดเจน ใช้ bullet point และตัวหนาเน้นตัวเลขสำคัญ พร้อมข้อเสนอแนะที่นำไปทำได้จริงทันที

{$focusBlock}

ข้อมูลสรุปเชิงสถิติของหน้า /queue-flow (JSON):
{$json}
PROMPT;
    }

    /**
     * Call Google Gemini REST API with automatic fallback across configured Flash models.
     *
     * @return array{analysis:string,model:string,generated_at:string}
     */
    public function analyze(array $report, string $question = ''): array
    {
        $apiKey = trim((string) ($this->config['api_key'] ?? ''));
        if ($apiKey === '') {
            throw new RuntimeException(
                'ยังไม่ได้ตั้งค่า GEMINI_API_KEY ในไฟล์ .env บนเซิร์ฟเวอร์ (ขอคีย์ฟรีได้ที่ https://aistudio.google.com/apikey แล้วเพิ่ม GEMINI_API_KEY=... ใน .env จากนั้นรัน php artisan config:clear)'
            );
        }

        $safeContext = $this->buildSafeSummaryContext($report);
        $prompt = $this->buildPrompt($safeContext, $question);

        $primary = $this->getConfiguredModel();
        $candidates = array_values(array_unique(array_merge(
            [$primary],
            (array) ($this->config['fallback_models'] ?? ['gemini-3.8-flash', 'gemini-2.5-flash', 'gemini-2.5-flash-lite'])
        )));

        $timeout = max(20, (int) ($this->config['timeout_seconds'] ?? 90));
        $lastError = 'ไม่สามารถเชื่อมต่อ Google Gemini API ได้';
        $rateLimitedModels = [];
        $tried = [];

        $callModel = function (string $model) use ($apiKey, $prompt, $timeout, &$lastError, &$rateLimitedModels): ?array {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
                . rawurlencode($model)
                . ':generateContent?key=' . rawurlencode($apiKey);

            $response = Http::timeout($timeout)
                ->acceptJson()
                ->asJson()
                ->post($url, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.35,
                        'maxOutputTokens' => 4096,
                    ],
                ]);

            if ($response->successful()) {
                $body = $response->json();
                $parts = $body['candidates'][0]['content']['parts'] ?? [];
                $textChunks = [];
                foreach ($parts as $part) {
                    if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                        $textChunks[] = $part['text'];
                    }
                }
                $analysis = trim(implode("\n", $textChunks));
                if ($analysis === '') {
                    throw new RuntimeException('Gemini ตอบกลับสำเร็จแต่ไม่มีข้อความบทวิเคราะห์ กรุณาลองใหม่อีกครั้ง');
                }

                return [
                    'analysis' => $analysis,
                    'model' => $model,
                    'generated_at' => now()->format('Y-m-d H:i:s'),
                ];
            }

            $status = $response->status();
            $errMsg = (string) ($response->json('error.message') ?? $response->body());

            if ($status === 404) {
                $lastError = "ไม่พบโมเดล {$model} ({$errMsg})";

                return null;
            }
            if ($status === 429) {
                $rateLimitedModels[] = $model;
                $lastError = "โมเดล {$model} ติดข้อจำกัดโควตา (429): " . mb_substr($errMsg, 0, 220);

                return null;
            }
            if ($status === 400 || $status === 401 || $status === 403) {
                throw new RuntimeException('GEMINI_API_KEY ไม่ถูกต้องหรือไม่มีสิทธิ์ใช้งาน กรุณาตรวจสอบคีย์ในไฟล์ .env (' . $status . ')');
            }

            $lastError = "Google Gemini API ตอบกลับรหัส {$status}: {$errMsg}";

            return null;
        };

        foreach ($candidates as $model) {
            $tried[$model] = true;
            $result = $callModel($model);
            if ($result !== null) {
                return $result;
            }
        }

        // Auto-discover latest available Gemini Flash / Flash-Lite models from Google API if candidates returned 404 or 429
        $discovered = $this->discoverFlashModels($apiKey, min($timeout, 15));
        foreach ($discovered as $model) {
            if (isset($tried[$model])) {
                continue;
            }
            $tried[$model] = true;
            $result = $callModel($model);
            if ($result !== null) {
                return $result;
            }
        }

        if (!empty($rateLimitedModels)) {
            $triedList = implode(', ', array_unique($rateLimitedModels));
            throw new RuntimeException(
                "โควตาฟรีของ Google Gemini เต็มทุกโมเดลที่ลอง ({$triedList}) — กรุณารอ 1 นาทีแล้วลองใหม่ หรือตรวจสอบ Quota ใน Google AI Studio ({$lastError})"
            );
        }

        throw new RuntimeException($lastError);
    }

    /**
     * Query Google's /v1beta/models endpoint to auto-discover available Gemini Flash models.
     *
     * @return array<int, string>
     */
    private function discoverFlashModels(string $apiKey, int $timeout): array
    {
        try {
            $res = Http::timeout($timeout)
                ->acceptJson()
                ->get('https://generativelanguage.googleapis.com/v1beta/models?key=' . rawurlencode($apiKey));

            if (!$res->successful()) {
                return [];
            }

            $models = (array) ($res->json('models') ?? []);
            $flash = [];
            $otherGemini = [];
            foreach ($models as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $methods = (array) ($m['supportedGenerationMethods'] ?? []);
                if (!in_array('generateContent', $methods, true)) {
                    continue;
                }
                $rawName = (string) ($m['name'] ?? '');
                $shortName = preg_replace('#^models/#', '', $rawName);
                if (!is_string($shortName) || stripos($shortName, 'gemini') === false) {
                    continue;
                }
                if (stripos($shortName, 'embedding') !== false || stripos($shortName, 'tts') !== false || stripos($shortName, 'image') !== false) {
                    continue;
                }
                if (stripos($shortName, 'flash') !== false) {
                    $flash[] = $shortName;
                } else {
                    $otherGemini[] = $shortName;
                }
            }

            rsort($flash, SORT_NATURAL);
            rsort($otherGemini, SORT_NATURAL);

            return array_slice(array_merge($flash, $otherGemini), 0, 5);
        } catch (\Throwable $e) {
            return [];
        }
    }
}
