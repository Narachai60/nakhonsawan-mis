<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$autoload = $root . '/vendor/autoload.php';

if (file_exists($autoload)) {
    require $autoload;
} else {
    // Standalone test harness (this workspace has no vendor/ directory)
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
        public function getHidden() { return $this->hidden ?? []; }
        public function getFillable() { return $this->fillable ?? []; }
    }');
    eval('namespace Illuminate\\Http; class Request {}');
    require_once $root . '/app/Services/HosxpStaffVerifier.php';
    require_once $root . '/app/Services/StaffCaptchaService.php';
    require_once $root . '/app/Http/Middleware/EnsureStaffAuthenticated.php';
    require_once $root . '/app/Models/StaffAccount.php';
}

use App\Http\Middleware\EnsureStaffAuthenticated;
use App\Models\StaffAccount;
use App\Services\HosxpStaffVerifier;
use App\Services\StaffCaptchaService;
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
    assertTrue($expected === $actual, "{$label} (expected=" . var_export($expected, true) . ", actual=" . var_export($actual, true) . ")");
}

final class MemorySessionStub implements Session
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

// 1. CID normalization & Thai mod-11 checksum
assertSameValue('1101700203450', HosxpStaffVerifier::normalizeCid('1-1017-00203-45-0'), 'normalizeCid strips hyphens');
assertSameValue(null, HosxpStaffVerifier::normalizeCid('12345'), 'normalizeCid rejects short input');
assertTrue(HosxpStaffVerifier::isValidThaiCid('1101700203450'), 'isValidThaiCid accepts valid mod-11 CID');
assertTrue(!HosxpStaffVerifier::isValidThaiCid('1101700203451'), 'isValidThaiCid rejects bad check digit');
assertTrue(!HosxpStaffVerifier::isValidThaiCid('110170020345'), 'isValidThaiCid rejects 12 digits');

// 2. Birth date parsing (Thai BE + AD)
assertSameValue('1987-03-15', HosxpStaffVerifier::normalizeBirthDate('15/03/2530'), 'normalizeBirthDate DD/MM/BBBB');
assertSameValue('1987-03-15', HosxpStaffVerifier::normalizeBirthDate('2530-03-15'), 'normalizeBirthDate BBBB-MM-DD');
assertSameValue('1987-03-15', HosxpStaffVerifier::normalizeBirthDate('15032530'), 'normalizeBirthDate DDMMBBBB');
assertSameValue('1987-03-15', HosxpStaffVerifier::normalizeBirthDate('1987-03-15'), 'normalizeBirthDate YYYY-MM-DD');
assertSameValue('1987-03-15', HosxpStaffVerifier::normalizeBirthDate('15/03/1987'), 'normalizeBirthDate DD/MM/YYYY');
assertSameValue('1987-03-15', HosxpStaffVerifier::normalizeBirthDate('15031987'), 'normalizeBirthDate DDMMYYYY');
assertSameValue(null, HosxpStaffVerifier::normalizeBirthDate('31/02/2530'), 'normalizeBirthDate rejects Feb 31');
assertSameValue(null, HosxpStaffVerifier::normalizeBirthDate('not-a-date'), 'normalizeBirthDate rejects garbage');
assertSameValue(null, HosxpStaffVerifier::normalizeBirthDate(''), 'normalizeBirthDate rejects empty');

// 3. Password policy
assertTrue(HosxpStaffVerifier::isStrongPassword('Mwghos2026'), 'isStrongPassword accepts letter+digit >=8');
assertTrue(!HosxpStaffVerifier::isStrongPassword('abc1234'), 'isStrongPassword rejects <8 chars');
assertTrue(!HosxpStaffVerifier::isStrongPassword('abcdefgh'), 'isStrongPassword rejects letters only');
assertTrue(!HosxpStaffVerifier::isStrongPassword('12345678'), 'isStrongPassword rejects digits only');

// 4. Offline SVG Math CAPTCHA
$captcha = new StaffCaptchaService();
$session = new MemorySessionStub();
$svg = $captcha->generateSvg($session);
assertTrue(str_starts_with($svg, '<svg ') && str_contains($svg, '</svg>'), 'CAPTCHA generates SVG markup');
assertTrue($session->has(StaffCaptchaService::SESSION_HASH_KEY), 'CAPTCHA stores HMAC hash in session');

// Valid answer accepted ONCE, replay rejected
$captcha->storeAnswer($session, '14');
assertTrue($captcha->verifyAndConsume($session, '14'), 'CAPTCHA accepts exact answer');
assertTrue(!$captcha->verifyAndConsume($session, '14'), 'CAPTCHA rejects replay after consume');

// Wrong answer rejected & cleared
$captcha->storeAnswer($session, '9');
assertTrue(!$captcha->verifyAndConsume($session, '8'), 'CAPTCHA rejects wrong answer');
assertTrue(!$captcha->verifyAndConsume($session, '9'), 'CAPTCHA clears challenge on wrong answer');

// Expired challenge rejected
$captcha->storeAnswer($session, '7');
$session->put(StaffCaptchaService::SESSION_EXPIRES_KEY, time() - 10);
assertTrue(!$captcha->verifyAndConsume($session, '7'), 'CAPTCHA rejects expired challenge');

// Non-numeric input rejected
$captcha->storeAnswer($session, '5');
assertTrue(!$captcha->verifyAndConsume($session, '5abc'), 'CAPTCHA rejects non-numeric answer');

// 5. Anti open-redirect sanitizeNextPath
assertSameValue('/queue-flow?tab=er', EnsureStaffAuthenticated::sanitizeNextPath('/queue-flow?tab=er'), 'sanitizeNextPath allows relative path');
assertSameValue('/dashboard', EnsureStaffAuthenticated::sanitizeNextPath('/dashboard'), 'sanitizeNextPath allows /dashboard');
assertSameValue('', EnsureStaffAuthenticated::sanitizeNextPath('https://evil.com'), 'sanitizeNextPath blocks external https');
assertSameValue('', EnsureStaffAuthenticated::sanitizeNextPath('//evil.com/phish'), 'sanitizeNextPath blocks protocol-relative URL');
assertSameValue('', EnsureStaffAuthenticated::sanitizeNextPath('/foo\\bar'), 'sanitizeNextPath blocks backslash');
assertSameValue('', EnsureStaffAuthenticated::sanitizeNextPath("/foo\r\nLocation: evil"), 'sanitizeNextPath blocks CRLF');

// 6. StaffAccount security properties
$model = new StaffAccount();
assertTrue(in_array('password', $model->getHidden(), true), 'StaffAccount hides password');
assertTrue(in_array('cid_hash', $model->getHidden(), true), 'StaffAccount hides cid_hash');
assertTrue(!in_array('is_active', $model->getFillable(), true), 'StaffAccount protects is_active from mass assignment');
$cidHash = StaffAccount::hashCid('1101700203451');
assertTrue((bool) preg_match('/^[a-f0-9]{64}$/', $cidHash), 'StaffAccount::hashCid returns 64-hex HMAC');
assertTrue(!str_contains($cidHash, '1101700203451'), 'StaffAccount::hashCid does not contain raw CID');

// 7. Route & security contracts
$qfRoutes = file_get_contents($root . '/routes/queue_flow.php') ?: '';
assertTrue(substr_count($qfRoutes, 'EnsureStaffAuthenticated') >= 6, 'routes/queue_flow.php protects all 6 OPD/ER individual/export routes');
assertTrue(str_contains($qfRoutes, 'throttle:mis-export'), 'routes/queue_flow.php preserves throttle:mis-export');
assertTrue(str_contains($qfRoutes, '[a-f0-9]{64}'), 'routes/queue_flow.php preserves visitToken hex regex');

$webRoutes = file_get_contents($root . '/routes/web.php') ?: '';
assertTrue(str_contains($webRoutes, "EnsureStaffAuthenticated::class . ':view_3d_visit'"), 'routes/web.php protects /dashboard/visit-map/{visitId}');
assertTrue(str_contains($webRoutes, "require __DIR__.'/staff.php';"), 'routes/web.php includes routes/staff.php');

$verifierSrc = file_get_contents($root . '/app/Services/HosxpStaffVerifier.php') ?: '';
assertTrue(!preg_match('/[^\x00-\x7F]/', $verifierSrc), 'HosxpStaffVerifier.php is pure ASCII (WIN874-safe)');
assertTrue(!preg_match('/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE)\b/i', $verifierSrc), 'HosxpStaffVerifier.php is strictly read-only');

$loginBlade = file_get_contents($root . '/resources/views/staff/login.blade.php') ?: '';
assertTrue(!preg_match('#https?://#i', $loginBlade), 'staff/login.blade.php has zero external CDN/URL dependencies');

$erJs = file_get_contents($root . '/public/js/queue-flow-er.js') ?: '';
assertTrue(!str_contains($erJs, 'colspan="14"'), 'queue-flow-er.js fixes colspan=14 to 15');
assertTrue(str_contains($erJs, 'authRequired') && str_contains($erJs, 'safeSameOriginLoginUrl'), 'queue-flow-er.js handles 401 authRequired safely');

$opdJs = file_get_contents($root . '/public/js/queue-flow-dashboard.js') ?: '';
assertTrue(str_contains($opdJs, 'authRequired') && str_contains($opdJs, 'safeSameOriginLoginUrl'), 'queue-flow-dashboard.js handles 401 authRequired safely');

$hfJs = file_get_contents($root . '/public/js/hospital-flow.js') ?: '';
assertTrue(str_contains($hfJs, 'r.status === 401') && str_contains($hfJs, 'replaceChildren(msg, link)'), 'hospital-flow.js handles 401 via safe DOM nodes');

$mwSrc = file_get_contents($root . '/app/Http/Middleware/EnsureStaffAuthenticated.php') ?: '';
assertTrue(str_contains($mwSrc, "str_contains(\$path, 'visit-map')"), 'EnsureStaffAuthenticated redirects AJAX 401 back to UI page');

echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
