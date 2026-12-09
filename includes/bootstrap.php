<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
if (!$secure && APP_TRUST_PROXY) {
    $secure = strtolower(trim(explode(',',(string)($_SERVER['HTTP_X_FORWARDED_PROTO']??''))[0])) === 'https';
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    session_name('OPGSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => (defined('APP_COOKIE_PATH') ? APP_COOKIE_PATH : '/'),
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

if (is_file(__DIR__ . '/../config/local.php') && strlen((string)APP_SECRET) < 32) {
    http_response_code(503);
    exit('APP_SECRET معتبر نیست. فایل config/local.php را اصلاح کنید.');
}

if (!is_installed() && !str_contains((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/install/')) {
    header('Location: ' . url('install/'));
    exit;
}
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';

spl_autoload_register(static function (string $class): void {
    foreach ([__DIR__ . '/../classes/', __DIR__ . '/../games/modules/'] as $base) {
        $file = $base . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('X-Permitted-Cross-Domain-Policies: none');
header('Cross-Origin-Opener-Policy: same-origin');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self' 'unsafe-inline'; font-src 'self' data:; script-src 'self' 'unsafe-inline'; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
if ($secure) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
require_once __DIR__ . '/../games/config.php';

// v2.2.5 diagnostics: correlate browser/API problems with a request id and capture fatal PHP errors.
$__opgRequestId=request_id();
header('X-Request-ID: '.$__opgRequestId);
register_shutdown_function(static function() use ($__opgRequestId): void {
    $err=error_get_last();
    if(!$err || !in_array((int)$err['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true)) return;
    app_log('request='.$__opgRequestId.' fatal='.$err['message'].' file='.$err['file'].':'.$err['line'],'php_fatal');
});
set_error_handler(static function(int $severity,string $message,string $file,int $line) use ($__opgRequestId): bool {
    if(!(error_reporting() & $severity)) return false;
    if(in_array($severity,[E_WARNING,E_USER_WARNING,E_RECOVERABLE_ERROR],true)){app_log('request='.$__opgRequestId.' severity='.$severity.' '.$message.' '.$file.':'.$line,'php_warning');return true;}
    return false;
});

// v2.2.18: when a super-admin resets a password with forced change enabled,
// keep the user inside the security flow until a new personal password is set.
if (is_installed()) {
    $forcedUser=current_user();
    $script=basename((string)($_SERVER['SCRIPT_NAME']??''));
    if($forcedUser && !empty($forcedUser['must_change_password']) && !in_array($script,['account_security.php','logout.php'],true)){
        flash('warning','مدیر کل رمز حساب شما را بازنشانی کرده است. لطفاً یک رمز شخصی جدید تعیین کنید.');
        redirect('account_security.php');
    }
}

// Maintenance mode is enforced for non-admin users after installation.
if (is_installed() && setting('maintenance_mode','0')==='1' && !str_contains((string)($_SERVER['SCRIPT_NAME']??''),'/admin/')) {
    $u=current_user();
    $maintenanceEntryPoints=['login.php','logout.php'];
    if(!in_array(basename((string)($_SERVER['SCRIPT_NAME']??'')),$maintenanceEntryPoints,true) && (!$u || !is_admin($u))){http_response_code(503);header('Retry-After: 600');exit('سایت موقتاً در حال بروزرسانی است. لطفاً کمی بعد دوباره تلاش کنید.');}
}

// Count malformed/forged writes too, before endpoints parse their JSON body.
if(str_contains((string)($_SERVER['SCRIPT_NAME']??''),'/api/')&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    $apiUser=current_user();
    if($apiUser&&!throttle('api_write_global',120,60,(int)$apiUser['id']))json_response(['ok'=>false,'message'=>'تعداد درخواست‌ها بیش از حد است.'],429);
}
