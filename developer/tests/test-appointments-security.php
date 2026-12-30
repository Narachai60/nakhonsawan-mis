<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$autoload = $root . '/vendor/autoload.php';

if (file_exists($autoload)) {
    require $autoload;
} else {
    // Standalone test harness (local workspace has no vendor/ directory)
    eval('namespace Illuminate\\Contracts\\Session; interface Session {
        public function getName();
        public function setName($name);
        public function getId();
        public function setId($id);
        public function start();
        public function save();
        public function all();
        public function exists($key);
        public function has($key);
        public function get($key, $default = null);
        public function pull($key, $default = null);
        public function put($key, $value = null);
        public function token();
        public function regenerateToken();
        public function remove($key);
        public function forget($keys);
        public function flush();
        public function migrate($destroy = false);
        public function regenerate($destroy = false);
        public function isStarted();
        public function previousUrl();
        public function setPreviousUrl($url);
        public function getHandler();
        public function handlerNeedsRequest();
        public function setRequestOnHandler($request);
    }');
    eval('namespace Illuminate\\Foundation\\Auth; class User {
        public array $attributes = [];
        public function __get($name) { return $this->attributes[$name] ?? null; }
        public function __set($name, $value) { $this->attributes[$name] = $value; }
        public function __isset($name) { return isset($this->attributes[$name]); }
        public function getHidden() { return $this->hidden ?? []; }
        public function getFillable() { return $this->fillable ?? []; }
    }');
    eval('namespace Illuminate\\Http; class Request {}');
    eval('namespace Illuminate\\Support\\Facades; class Log {
        public static function warning($m, array $c = []) {}
        public static function error($m, array $c = []) {}
    }');
    require_once $root . '/app/Services/TotpService.php';
    require_once $root . '/app/Services/StaffCaptchaService.php';
    require_once $root . '/app/Services/HosxpStaffVerifier.php';
    require_once $root . '/app/Services/AppointmentAuditLogger.php';
    require_once $root . '/app/Models/StaffAccount.php';
    eval('namespace Illuminate\\Http\\Middleware; class TrustProxies {}');
    require_once $root . '/app/Http/Middleware/TrustProxies.php';
}

use App\Http\Middleware\TrustProxies;
use App\Models\StaffAccount;
use App\Services\AppointmentAuditLogger;
use App\Services\HosxpStaffVerifier;
use App\Services\StaffCaptchaService;
use App\Services\TotpService;
use Illuminate\Contracts\Session\Session;

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

function assertSameValue($expected, $actual, string $label): void
{
    assertTrue(
        $expected === $actual,
        "{$label} (expected=" . var_export($expected, true) . ', actual=' . var_export($actual, true) . ')'
    );
}

final class ApptMemorySessionStub implements Session
{
    private array $data = [];

    public function getName() { return 'test'; }
    public function setName($name) {}
    public function getId() { return 'stub'; }
    public function setId($id) {}
    public function start() { return true; }
    public function save() {}
    public function all() { return $this->data; }
    public function exists($key) { return array_key_exists($key, $this->data); }
    public function has($key) { return isset($this->data[$key]); }
    public function get($key, $default = null) { return $this->data[$key] ?? $default; }
    public function pull($key, $default = null)
    {
        $v = $this->data[$key] ?? $default;
        unset($this->data[$key]);
        return $v;
    }
    public function put($key, $value = null)
    {
        if (is_array($key)) {
            foreach ($key as $k => $v) {
                $this->data[$k] = $v;
            }
        } else {
            $this->data[$key] = $value;
        }
    }
    public function token() { return 'tok'; }
    public function regenerateToken() {}
    public function remove($key) { return $this->pull($key); }
    public function forget($keys)
    {
        foreach ((array) $keys as $k) {
            unset($this->data[$k]);
        }
    }
    public function flush() { $this->data = []; }
    public function migrate($destroy = false) { return true; }
    public function regenerate($destroy = false) { return true; }
    public function isStarted() { return true; }
    public function previousUrl() { return null; }
    public function setPreviousUrl($url) {}
    public function getHandler() { return null; }
    public function handlerNeedsRequest() { return false; }
    public function setRequestOnHandler($request) {}
}

// =========================================================================
// 1. TotpService: RFC 6238 SHA1 6-digit vectors, window, replay, recovery, QR
// =========================================================================
$totp = new TotpService();
$sec1 = $totp->generateSecret(20);
$sec2 = $totp->generateSecret(20);
assertTrue((bool) preg_match('/^[A-Z2-7]{32}$/', $sec1), 'TotpService::generateSecret returns 32-char Base32 uppercase');
assertTrue($sec1 !== $sec2, 'TotpService::generateSecret produces distinct random secrets');

$uri = $totp->buildOtpAuthUri('Maewong Hospital MIS', 'Staff-3450', $sec1);
assertTrue(str_starts_with($uri, 'otpauth://totp/'), 'TotpService::buildOtpAuthUri starts with otpauth://totp/');
assertTrue(str_contains($uri, 'secret=' . $sec1), 'TotpService::buildOtpAuthUri embeds Base32 secret');
assertTrue(str_contains($uri, 'algorithm=SHA1&digits=6&period=30'), 'TotpService::buildOtpAuthUri specifies SHA1/6/30');

// RFC 6238 Appendix B SHA1 test secret: "12345678901234567890" -> Base32 GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ
// 8-digit vectors: T=59 => 94287082 (6-digit: 287082), T=1111111109 => 07081804 (081804), T=1234567890 => 89005924 (005924)
$rfcSecret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

$v1 = $totp->verifyCode($rfcSecret, '287082', null, 0, 59);
assertSameValue(true, $v1['valid'], 'RFC 6238 SHA1 vector T=59 (287082) accepted');
assertSameValue(1, $v1['step'], 'RFC 6238 SHA1 vector T=59 returns step=1');

$v2 = $totp->verifyCode($rfcSecret, '081804', null, 0, 1111111109);
assertSameValue(true, $v2['valid'], 'RFC 6238 SHA1 vector T=1111111109 (081804) accepted');
assertSameValue(37037036, $v2['step'], 'RFC 6238 SHA1 vector T=1111111109 returns step=37037036');

$v3 = $totp->verifyCode($rfcSecret, '005924', null, 0, 1234567890);
assertSameValue(true, $v3['valid'], 'RFC 6238 SHA1 vector T=1234567890 (005924) accepted');
assertSameValue(41152263, $v3['step'], 'RFC 6238 SHA1 vector T=1234567890 returns step=41152263');

// +/-1 step window tolerance
$winPrev = $totp->verifyCode($rfcSecret, '287082', null, 1, 60); // currentStep=2, code is step 1 (offset -1)
assertSameValue(true, $winPrev['valid'], 'TotpService accepts -1 step within window=1');
assertSameValue(1, $winPrev['step'], 'TotpService -1 step returns matched step=1');

$winNext = $totp->verifyCode($rfcSecret, '287082', null, 1, 29); // currentStep=0, code is step 1 (offset +1)
assertSameValue(true, $winNext['valid'], 'TotpService accepts +1 step within window=1');
assertSameValue(1, $winNext['step'], 'TotpService +1 step returns matched step=1');

$winOut = $totp->verifyCode($rfcSecret, '287082', null, 1, 120); // currentStep=4, step 1 outside +/-1
assertSameValue(false, $winOut['valid'], 'TotpService rejects code outside +/-1 step window');

// Replay rejection (step <= lastUsedStep)
$replayEq = $totp->verifyCode($rfcSecret, '287082', 1, 1, 59);
assertSameValue(false, $replayEq['valid'], 'TotpService rejects replay when step == lastUsedStep');
$replayLt = $totp->verifyCode($rfcSecret, '287082', 2, 1, 60);
assertSameValue(false, $replayLt['valid'], 'TotpService rejects replay when step < lastUsedStep');
$badCode = $totp->verifyCode($rfcSecret, '000000', null, 1, 59);
assertSameValue(false, $badCode['valid'], 'TotpService rejects wrong 6-digit code');
$badFmt = $totp->verifyCode($rfcSecret, '12345', null, 1, 59);
assertSameValue(false, $badFmt['valid'], 'TotpService rejects non-6-digit input');

// Recovery codes generation & single-use consumption
$rec = $totp->generateRecoveryCodes(8);
assertSameValue(8, count($rec['plain']), 'TotpService generates 8 plain recovery codes');
assertSameValue(8, count($rec['hashes']), 'TotpService generates 8 recovery code hashes');
assertTrue((bool) preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $rec['plain'][0]), 'Recovery code matches XXXX-XXXX format');
assertTrue(str_starts_with($rec['hashes'][0], '$2y$12$'), 'Recovery code hash uses bcrypt cost 12');

$c1 = $totp->consumeRecoveryCode($rec['hashes'], strtolower(str_replace('-', '', $rec['plain'][2])));
assertSameValue(true, $c1['valid'], 'consumeRecoveryCode accepts valid code (case/hyphen insensitive)');
assertSameValue(7, count($c1['remaining']), 'consumeRecoveryCode removes consumed code from remaining list');

$cReplay = $totp->consumeRecoveryCode($c1['remaining'], $rec['plain'][2]);
assertSameValue(false, $cReplay['valid'], 'consumeRecoveryCode rejects replay of already-consumed code');
assertSameValue(7, count($cReplay['remaining']), 'consumeRecoveryCode keeps remaining count intact on replay');

$cWrong = $totp->consumeRecoveryCode($c1['remaining'], 'ZZZZ-ZZZZ');
assertSameValue(false, $cWrong['valid'], 'consumeRecoveryCode rejects invalid code');
assertSameValue(7, count($cWrong['remaining']), 'consumeRecoveryCode preserves remaining hashes on invalid code');

// Offline QR SVG generation (zero external URLs, valid XML + <path>)
$qrSvg = $totp->renderQrSvg($uri, 5, 4);
assertTrue(str_starts_with($qrSvg, '<svg ') && str_ends_with($qrSvg, '</svg>'), 'TotpService::renderQrSvg returns <svg>...</svg>');
assertTrue(str_contains($qrSvg, '<path d="M'), 'TotpService::renderQrSvg renders QR modules via <path>');
$qrNoXmlns = str_replace('http://www.w3.org/2000/svg', '', $qrSvg);
assertTrue(!preg_match('#https?://#i', $qrNoXmlns), 'TotpService::renderQrSvg contains ZERO external http/https URLs');
assertTrue(@simplexml_load_string($qrSvg) !== false, 'TotpService::renderQrSvg outputs well-formed SVG XML');

// =========================================================================
// 2. StaffCaptchaService: Vector SVG (<path>, ZERO <text>) & backward compat
// =========================================================================
$captcha = new StaffCaptchaService();
$session = new ApptMemorySessionStub();

$vecSvg = $captcha->generateVectorSvg($session, 'appt_captcha', 120);
assertTrue(str_starts_with($vecSvg, '<svg ') && str_contains($vecSvg, '</svg>'), 'generateVectorSvg returns <svg> markup');
assertTrue(str_contains($vecSvg, '<path '), 'generateVectorSvg renders glyphs with <path> elements');
assertTrue(!preg_match('/<text\b/i', $vecSvg), 'generateVectorSvg contains ZERO <text> elements');
assertTrue(@simplexml_load_string($vecSvg) !== false, 'generateVectorSvg outputs well-formed SVG XML');
assertTrue($session->has('appt_captcha_hash') && $session->has('appt_captcha_expires'), 'generateVectorSvg stores scoped session keys');

// Single-use consume & replay rejection
$captcha->storeAnswerFor($session, '21', 'appt_captcha', 120);
assertTrue($captcha->verifyAndConsumeFor($session, '21', 'appt_captcha'), 'verifyAndConsumeFor accepts exact answer');
assertTrue(!$captcha->verifyAndConsumeFor($session, '21', 'appt_captcha'), 'verifyAndConsumeFor rejects replay after consume');

// Wrong answer rejected & cleared
$captcha->storeAnswerFor($session, '13', 'appt_captcha', 120);
assertTrue(!$captcha->verifyAndConsumeFor($session, '12', 'appt_captcha'), 'verifyAndConsumeFor rejects wrong answer');
assertTrue(!$captcha->verifyAndConsumeFor($session, '13', 'appt_captcha'), 'verifyAndConsumeFor clears challenge after wrong answer');

// Expired challenge rejected
$captcha->storeAnswerFor($session, '9', 'appt_captcha', 120);
$session->put('appt_captcha_expires', time() - 5);
assertTrue(!$captcha->verifyAndConsumeFor($session, '9', 'appt_captcha'), 'verifyAndConsumeFor rejects expired challenge');

// Legacy generateSvg() backward compatibility
$legacySvg = $captcha->generateSvg($session);
assertTrue(str_starts_with($legacySvg, '<svg ') && str_contains($legacySvg, '</svg>'), 'Legacy generateSvg() remains functional');
$captcha->storeAnswer($session, '15');
assertTrue($captcha->verifyAndConsume($session, '15'), 'Legacy verifyAndConsume() remains functional');

// =========================================================================
// 3. HosxpStaffVerifier::isHighSecurityPassword
// =========================================================================
assertTrue(HosxpStaffVerifier::isHighSecurityPassword('Mwghos2026!', '1101700203450', '1987-03-15'), 'isHighSecurityPassword accepts Mwghos2026!');
assertTrue(!HosxpStaffVerifier::isHighSecurityPassword('Mwghos20!', '1101700203450', '1987-03-15'), 'isHighSecurityPassword rejects <10 chars');
assertTrue(!HosxpStaffVerifier::isHighSecurityPassword('mwghos2026!', '1101700203450', '1987-03-15'), 'isHighSecurityPassword rejects missing uppercase');
assertTrue(!HosxpStaffVerifier::isHighSecurityPassword('MWGHOS2026!', '1101700203450', '1987-03-15'), 'isHighSecurityPassword rejects missing lowercase');
assertTrue(!HosxpStaffVerifier::isHighSecurityPassword('MwghosPass!', '1101700203450', '1987-03-15'), 'isHighSecurityPassword rejects missing digit');
assertTrue(!HosxpStaffVerifier::isHighSecurityPassword('Mwg110170ab!', '1101700203450', '1987-03-15'), 'isHighSecurityPassword rejects 6+ digits of CID (prefix)');
assertTrue(!HosxpStaffVerifier::isHighSecurityPassword('Mwg020345ab!', '1101700203450', '1987-03-15'), 'isHighSecurityPassword rejects 6+ digits of CID (middle)');
assertTrue(!HosxpStaffVerifier::isHighSecurityPassword('Mwg15032530!', '1101700203450', '1987-03-15'), 'isHighSecurityPassword rejects Thai BE DOB DDMMBBBB (15032530)');
assertTrue(!HosxpStaffVerifier::isHighSecurityPassword('Mwg19870315!', '1101700203450', '1987-03-15'), 'isHighSecurityPassword rejects AD DOB YYYYMMDD (19870315)');
assertTrue(!HosxpStaffVerifier::isHighSecurityPassword('Mwg15031987!', '1101700203450', '1987-03-15'), 'isHighSecurityPassword rejects AD DOB DDMMYYYY (15031987)');
assertTrue(!HosxpStaffVerifier::isHighSecurityPassword('Mwg25300315!', '1101700203450', '15/03/2530'), 'isHighSecurityPassword rejects Thai BE DOB BBBBMMDD (25300315)');

// =========================================================================
// 4. AppointmentAuditLogger: ipPrefix, uaHash, computeEntryHash, sanitizeMeta
// =========================================================================
assertSameValue('10.24.88.0/24', AppointmentAuditLogger::ipPrefix('10.24.88.142'), 'AppointmentAuditLogger::ipPrefix masks IPv4 to /24');
assertSameValue('2001:db8:85a3:1234::/64', AppointmentAuditLogger::ipPrefix('2001:0db8:85a3:1234:5678:8a2e:0370:7334'), 'AppointmentAuditLogger::ipPrefix masks IPv6 to /64');
assertSameValue('unknown', AppointmentAuditLogger::ipPrefix('not-an-ip'), 'AppointmentAuditLogger::ipPrefix handles invalid IP');
assertSameValue('unknown', AppointmentAuditLogger::ipPrefix(null), 'AppointmentAuditLogger::ipPrefix handles null');

$ua1 = AppointmentAuditLogger::uaHash('Mozilla/5.0');
assertTrue((bool) preg_match('/^[a-f0-9]{64}$/', $ua1), 'AppointmentAuditLogger::uaHash returns 64-hex SHA-256');
assertSameValue($ua1, AppointmentAuditLogger::uaHash('Mozilla/5.0'), 'AppointmentAuditLogger::uaHash is deterministic');

$basePayload = [
    'event_uuid' => '550e8400-e29b-41d4-a716-446655440000',
    'staff_account_id' => 7,
    'action' => 'appt_view_calendar',
    'http_status' => 200,
    'ip_prefix' => '10.24.88.0/24',
    'meta_json' => '{"month":"2026-12"}',
    'created_at' => '2026-12-30 10:00:00',
];
$reorderedPayload = array_reverse($basePayload, true);

$h1 = AppointmentAuditLogger::computeEntryHash(AppointmentAuditLogger::GENESIS_HASH, $basePayload);
$h2 = AppointmentAuditLogger::computeEntryHash(AppointmentAuditLogger::GENESIS_HASH, $reorderedPayload);
assertTrue((bool) preg_match('/^[a-f0-9]{64}$/', $h1), 'computeEntryHash returns 64-hex HMAC-SHA256');
assertSameValue($h1, $h2, 'computeEntryHash is deterministic regardless of key order');

// Tamper detection: changing any field or prevHash must change hash
$tamperPrev = AppointmentAuditLogger::computeEntryHash(str_repeat('a', 64), $basePayload);
assertTrue($tamperPrev !== $h1, 'computeEntryHash detects prevHash tampering');

$tamperAction = $basePayload;
$tamperAction['action'] = 'appt_login_ok';
assertTrue(AppointmentAuditLogger::computeEntryHash(AppointmentAuditLogger::GENESIS_HASH, $tamperAction) !== $h1, 'computeEntryHash detects action tampering');

$tamperStaff = $basePayload;
$tamperStaff['staff_account_id'] = 8;
assertTrue(AppointmentAuditLogger::computeEntryHash(AppointmentAuditLogger::GENESIS_HASH, $tamperStaff) !== $h1, 'computeEntryHash detects staff_account_id tampering');

$tamperMeta = $basePayload;
$tamperMeta['meta_json'] = '{"month":"2026-11"}';
assertTrue(AppointmentAuditLogger::computeEntryHash(AppointmentAuditLogger::GENESIS_HASH, $tamperMeta) !== $h1, 'computeEntryHash detects meta_json tampering');

$sanitized = AppointmentAuditLogger::sanitizeMeta([
    'month' => '2026-12',
    'clinic' => '047',
    'hn' => '000123456',
    'cid' => '1101700203450',
    'password' => 'secret123',
    'birth_date' => '1987-03-15',
    'totp' => '123456',
    'secret' => 'ABCDEF',
    'nested' => ['user_cid' => '123', 'safe' => 'ok'],
]);
assertTrue(!array_key_exists('hn', $sanitized) && !array_key_exists('cid', $sanitized) && !array_key_exists('password', $sanitized) && !array_key_exists('birth_date', $sanitized) && !array_key_exists('totp', $sanitized) && !array_key_exists('secret', $sanitized), 'AppointmentAuditLogger::sanitizeMeta strips forbidden PII/secret keys');
assertTrue(!array_key_exists('user_cid', $sanitized['nested']) && ($sanitized['nested']['safe'] ?? '') === 'ok', 'AppointmentAuditLogger::sanitizeMeta recursively strips nested PII keys');
assertSameValue('2026-12', $sanitized['month'] ?? null, 'AppointmentAuditLogger::sanitizeMeta preserves safe metadata');

// =========================================================================
// 5. StaffAccount, TrustProxies & config/appointments.php
// =========================================================================
$acct = new StaffAccount();
foreach (['password', 'cid_hash', 'totp_secret_encrypted', 'totp_recovery_codes', 'appt_session_token_hash'] as $hiddenCol) {
    assertTrue(in_array($hiddenCol, $acct->getHidden(), true), "StaffAccount hides {$hiddenCol}");
}
foreach (['is_active', 'locked_until', 'failed_login_count', 'totp_secret_encrypted', 'totp_enabled_at', 'totp_last_step', 'totp_recovery_codes', 'appt_session_token_hash', 'appt_session_expires_at', 'password_policy_version'] as $protectedCol) {
    assertTrue(!in_array($protectedCol, $acct->getFillable(), true), "StaffAccount excludes {$protectedCol} from fillable");
}
assertSameValue(false, $acct->hasTotpEnabled(), 'StaffAccount::hasTotpEnabled false by default');
assertSameValue(false, $acct->hasUpgradedPasswordPolicy(), 'StaffAccount::hasUpgradedPasswordPolicy false by default');
assertSameValue(false, $acct->isLockedOut(), 'StaffAccount::isLockedOut false by default');
$acct->totp_secret_encrypted = 'enc';
$acct->totp_enabled_at = new DateTimeImmutable();
$acct->password_policy_version = 2;
$acct->locked_until = new DateTimeImmutable('+5 minutes');
assertSameValue(true, $acct->hasTotpEnabled(), 'StaffAccount::hasTotpEnabled true when secret + timestamp set');
assertSameValue(true, $acct->hasUpgradedPasswordPolicy(), 'StaffAccount::hasUpgradedPasswordPolicy true when version >= 2');
assertSameValue(true, $acct->isLockedOut(), 'StaffAccount::isLockedOut true when locked_until in future');

assertSameValue(['10.0.0.1', '192.168.1.0/24'], TrustProxies::parseTrustedProxies('10.0.0.1, *, 192.168.1.0/24, **'), 'TrustProxies::parseTrustedProxies ignores wildcards and keeps valid IPs/CIDRs');
assertSameValue(null, TrustProxies::parseTrustedProxies('*'), 'TrustProxies::parseTrustedProxies returns null for wildcard only');
assertSameValue(null, TrustProxies::parseTrustedProxies(''), 'TrustProxies::parseTrustedProxies returns null for empty');

$apptCfg = require $root . '/config/appointments.php';
assertSameValue(300, $apptCfg['idle_timeout_seconds'] ?? null, 'config/appointments.php idle_timeout_seconds=300');
assertSameValue(900, $apptCfg['absolute_ttl_seconds'] ?? null, 'config/appointments.php absolute_ttl_seconds=900');
assertSameValue(120, $apptCfg['captcha_ttl_seconds'] ?? null, 'config/appointments.php captcha_ttl_seconds=120');
assertSameValue(92, $apptCfg['max_range_days'] ?? null, 'config/appointments.php max_range_days=92');
assertTrue(($apptCfg['lookahead_days'] ?? 0) >= 400, 'config/appointments.php lookahead_days >= 400 (covers full next year)');
assertTrue(($apptCfg['bcrypt_rounds'] ?? 0) >= 12, 'config/appointments.php bcrypt_rounds >= 12');

// =========================================================================
// 6. Static & Contract Security Audits across all created/edited files
// =========================================================================

// 6a. AppointmentCapacityService.php
$capSrc = file_get_contents($root . '/app/Services/AppointmentCapacityService.php') ?: '';
assertTrue(!preg_match('/[^\x00-\x7F]/', $capSrc), 'AppointmentCapacityService.php is 100% pure ASCII (WIN874-safe)');
assertTrue(!preg_match('/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE)\b/i', $capSrc), 'AppointmentCapacityService.php is strictly Read-Only (zero DML/DDL)');
assertTrue(!preg_match('/\b(hn|cid|fname|lname|vn|oapp_id|patient_name)\b/i', $capSrc), 'AppointmentCapacityService.php has ZERO PII columns (hn/cid/fname/lname/vn/oapp_id)');
assertTrue(!preg_match('/oapp\.note\b|\bnote\s+AS\b|\'note\'/i', $capSrc), 'AppointmentCapacityService.php never selects oapp.note');
assertTrue(str_contains($capSrc, 'opd_queue_schedule') && str_contains($capSrc, 'slot_count') && str_contains($capSrc, 'confirm_count') && str_contains($capSrc, 'available_count'), 'AppointmentCapacityService.php reads primary capacity from HOSxP opd_queue_schedule');
assertTrue(str_contains($capSrc, 'opd_qs_slot') && str_contains($capSrc, 'slot_busy') && str_contains($capSrc, 'slot_register') && str_contains($capSrc, 'opd_qs_schedule_tmpl_type_id'), 'AppointmentCapacityService.php supports opd_qs_slot fallback & opd_qs_schedule_tmpl_type_id without PII');
assertTrue(str_contains($capSrc, 'fetchClinicSlotDetails') && str_contains($capSrc, 'time_slots') && str_contains($capSrc, 'full_clinics_count'), 'AppointmentCapacityService.php returns per-clinic time_slots and full_clinics_count without PII');
assertTrue(str_contains($capSrc, 'opd_qs_slot_summary') && str_contains($capSrc, 'interval_summary_text') && str_contains($capSrc, 'fetchScheduleWindows') && str_contains($capSrc, 'schedule_windows'), 'AppointmentCapacityService.php integrates opd_qs_slot_summary and HOSxP schedule_windows without PII');
assertTrue(str_contains($capSrc, 'buildQueueScheduleTmplFilter') && str_contains($capSrc, 'queue_slot_number') && str_contains($capSrc, 'queue_range'), 'AppointmentCapacityService.php filters appointment template type via opd_queue_schedule_id and computes Zero-PII queue_range');

// 6b. HosxpStaffVerifier.php
$verSrc = file_get_contents($root . '/app/Services/HosxpStaffVerifier.php') ?: '';
assertTrue(!preg_match('/[^\x00-\x7F]/', $verSrc), 'HosxpStaffVerifier.php is 100% pure ASCII (WIN874-safe)');
assertTrue(!preg_match('/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE)\b/i', $verSrc), 'HosxpStaffVerifier.php is strictly Read-Only');

// 6c. EnsureAppointmentAuthenticated.php (all 7 security controls)
$mwSrc = file_get_contents($root . '/app/Http/Middleware/EnsureAppointmentAuthenticated.php') ?: '';
assertTrue(!str_contains($mwSrc, "Auth::guard('staff')"), 'EnsureAppointmentAuthenticated never trusts Auth::guard("staff")');
assertTrue(str_contains($mwSrc, 'idle_timeout_seconds') && str_contains($mwSrc, '300'), 'EnsureAppointmentAuthenticated enforces 300s idle timeout');
assertTrue(str_contains($mwSrc, 'absolute_ttl_seconds') && str_contains($mwSrc, '900'), 'EnsureAppointmentAuthenticated enforces 900s absolute TTL');
assertTrue(str_contains($mwSrc, 'appt_session_token_hash'), 'EnsureAppointmentAuthenticated enforces single active session token hash');
assertTrue(str_contains($mwSrc, 'appt_password_hash'), 'EnsureAppointmentAuthenticated checks appt_password_hash binding');
assertTrue(str_contains($mwSrc, 'appt_ip_prefix') && str_contains($mwSrc, 'appt_ua_hash'), 'EnsureAppointmentAuthenticated checks IP prefix & UA hash binding');
assertTrue(str_contains($mwSrc, 'X-Appt-Window-Token'), 'EnsureAppointmentAuthenticated verifies X-Appt-Window-Token on AJAX');
assertTrue(str_contains($mwSrc, 'hasTotpEnabled') && str_contains($mwSrc, 'hasUpgradedPasswordPolicy'), 'EnsureAppointmentAuthenticated requires TOTP + upgraded password policy');

// 6d. AppointmentSecurityHeaders.php
$hdrSrc = file_get_contents($root . '/app/Http/Middleware/AppointmentSecurityHeaders.php') ?: '';
assertTrue(str_contains($hdrSrc, 'Cache-Control') && str_contains($hdrSrc, 'no-store'), 'AppointmentSecurityHeaders sets Cache-Control: no-store');
assertTrue(str_contains($hdrSrc, "'X-Frame-Options', 'DENY'"), 'AppointmentSecurityHeaders sets X-Frame-Options: DENY');
assertTrue(str_contains($hdrSrc, "'Referrer-Policy', 'no-referrer'"), 'AppointmentSecurityHeaders sets Referrer-Policy: no-referrer');
assertTrue(str_contains($hdrSrc, 'Cross-Origin-Opener-Policy') && str_contains($hdrSrc, 'Cross-Origin-Resource-Policy'), 'AppointmentSecurityHeaders sets COOP and CORP');
assertTrue(str_contains($hdrSrc, 'Content-Security-Policy') && str_contains($hdrSrc, "nonce-{\$nonce}") && str_contains($hdrSrc, "frame-ancestors 'none'"), 'AppointmentSecurityHeaders sets nonce-based CSP with frame-ancestors none');

// 6e. StaffAuthController.php & AppointmentAuthController.php
$staffCtrlSrc = file_get_contents($root . '/app/Http/Controllers/StaffAuthController.php') ?: '';
assertTrue(!str_contains($staffCtrlSrc, 'withInput'), 'StaffAuthController.php never calls withInput() to flash cid/birth_date');
assertTrue(str_contains($staffCtrlSrc, 'DUMMY_PASSWORD_HASH'), 'StaffAuthController.php equalizes login timing with dummy Hash::check');

$apptAuthSrc = file_get_contents($root . '/app/Http/Controllers/AppointmentAuthController.php') ?: '';
assertTrue(!str_contains($apptAuthSrc, 'withInput'), 'AppointmentAuthController.php never calls withInput()');
assertTrue(str_contains($apptAuthSrc, 'DUMMY_BCRYPT_HASH'), 'AppointmentAuthController.php equalizes login timing with dummy bcrypt');
assertTrue(str_contains($apptAuthSrc, 'isActiveStaffByCid'), 'AppointmentAuthController.php performs live HOSxP active check');
assertTrue(str_contains($apptAuthSrc, 'verifyAndConsumeFor') && str_contains($apptAuthSrc, 'generateVectorSvg'), 'AppointmentAuthController.php uses Vector SVG CAPTCHA');

// 6f. Blade views & CSS
$bladeFiles = [
    'resources/views/appointments/login.blade.php',
    'resources/views/appointments/enroll.blade.php',
    'resources/views/appointments/index.blade.php',
];
foreach ($bladeFiles as $rel) {
    $src = file_get_contents($root . '/' . $rel) ?: '';
    assertTrue(!preg_match('#https?://#i', $src), "{$rel} has ZERO external http/https CDN URLs");
    assertTrue(!preg_match('/\bold\s*\(\s*[\'"](cid|password|totp_code|new_password)/i', $src), "{$rel} has ZERO old() flashing of sensitive inputs");
    assertTrue(!preg_match('/\bon[a-z]+\s*=/i', $src), "{$rel} has ZERO inline event handlers (onclick= etc.)");
    assertTrue(!preg_match('/\bstyle\s*=/i', $src), "{$rel} has ZERO inline style= attributes");
    // Verify every <style> and <script> tag has nonce=
    preg_match_all('/<(style|script)\b[^>]*>/i', $src, $tags);
    $allNonced = true;
    foreach ($tags[0] as $tag) {
        if (!str_contains($tag, 'nonce=')) {
            $allNonced = false;
        }
    }
    assertTrue($allNonced, "{$rel} attaches CSP nonce to every <style>/<script> tag");
}

$loginBlade = file_get_contents($root . '/resources/views/appointments/login.blade.php') ?: '';
assertTrue((bool) preg_match('/<img\b[^>]*id="apptCaptchaImg"/i', $loginBlade), 'appointments/login.blade.php renders CAPTCHA via <img> (zero innerHTML)');

$indexBlade = file_get_contents($root . '/resources/views/appointments/index.blade.php') ?: '';
assertTrue(str_contains($indexBlade, '$remainingIdleSec') && str_contains($indexBlade, '$remainingAbsSec'), 'appointments/index.blade.php binds controller remainingIdleSec & remainingAbsSec');

$apptCss = file_get_contents($root . '/public/css/appointments.css') ?: '';
assertTrue(!preg_match('#https?://#i', $apptCss) && !preg_match('/@import\b/i', $apptCss), 'public/css/appointments.css has ZERO external URLs or @import');

// 6g. public/js/appointments.js
$apptJs = file_get_contents($root . '/public/js/appointments.js') ?: '';
assertTrue(!preg_match('/\b(innerHTML|outerHTML|insertAdjacentHTML|eval)\b|\bnew\s+Function\b/', $apptJs), 'public/js/appointments.js has ZERO innerHTML/outerHTML/insertAdjacentHTML/eval');
assertTrue(str_contains($apptJs, 'sessionStorage'), 'public/js/appointments.js stores window token in sessionStorage');
assertTrue(str_contains($apptJs, 'X-Appt-Window-Token'), 'public/js/appointments.js sends X-Appt-Window-Token header');
assertTrue(str_contains($apptJs, 'sendBeacon'), 'public/js/appointments.js uses navigator.sendBeacon for lock/pagehide');
assertTrue(str_contains($apptJs, 'replaceChildren'), 'public/js/appointments.js uses safe DOM replaceChildren()');

// 6h. Routes & Rate Limiters & Migration
$apptRoutes = file_get_contents($root . '/routes/appointments.php') ?: '';
assertTrue(str_contains($apptRoutes, 'AppointmentSecurityHeaders::class'), 'routes/appointments.php wraps all routes with AppointmentSecurityHeaders');
assertTrue(str_contains($apptRoutes, 'EnsureAppointmentAuthenticated::class') && str_contains($apptRoutes, "EnsureAppointmentAuthenticated::class . ':ajax'"), 'routes/appointments.php protects page & AJAX routes with EnsureAppointmentAuthenticated');
assertTrue(str_contains($apptRoutes, 'throttle:appt-auth') && str_contains($apptRoutes, 'throttle:appt-captcha') && str_contains($apptRoutes, 'throttle:appt-json'), 'routes/appointments.php enforces appt-auth/appt-captcha/appt-json throttles');

$webRoutes = file_get_contents($root . '/routes/web.php') ?: '';
assertTrue(str_contains($webRoutes, "require __DIR__.'/appointments.php';"), 'routes/web.php includes routes/appointments.php');

$rspSrc = file_get_contents($root . '/app/Providers/RouteServiceProvider.php') ?: '';
assertTrue(str_contains($rspSrc, "RateLimiter::for('appt-auth'") && str_contains($rspSrc, "RateLimiter::for('appt-captcha'") && str_contains($rspSrc, "RateLimiter::for('appt-json'"), 'RouteServiceProvider registers appt-auth, appt-captcha, and appt-json rate limiters');

$migSrc = file_get_contents($root . '/database/migrations/2026_12_30_000001_harden_staff_auth_and_add_appointment_security_tables.php') ?: '';
assertTrue(str_contains($migSrc, 'WorkspaceDatabase::name()'), 'Migration targets local MIS WorkspaceDatabase only');
assertTrue(str_contains($migSrc, 'mis_appt_audit_logs') && str_contains($migSrc, 'prev_hash') && str_contains($migSrc, 'entry_hash'), 'Migration creates hash-chained mis_appt_audit_logs table');

echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
