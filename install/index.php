<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

$root = dirname(__DIR__);
$lock = $root.'/storage/installed.lock';
$local = $root.'/config/local.php';
if (is_file($lock) || is_file($local)) {
    http_response_code(404);
    exit('Installer disabled.');
}

$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('OPGINSTALL');
    session_set_cookie_params([
        'lifetime'=>0,
        'path'=>'/',
        'secure'=>$secure,
        'httponly'=>true,
        'samesite'=>'Strict',
    ]);
    session_start();
}
if (!isset($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$success = false;
$requirements = [
    'php'=>version_compare(PHP_VERSION, '8.1.0', '>='),
    'pdo_mysql'=>extension_loaded('pdo_mysql'),
    'mbstring'=>extension_loaded('mbstring'),
    'json'=>extension_loaded('json'),
    'gd'=>extension_loaded('gd'),
    'fileinfo'=>extension_loaded('fileinfo'),
    'openssl'=>extension_loaded('openssl'),
    'zip'=>extension_loaded('zip'),
    'config_writable'=>is_writable($root.'/config'),
    'storage_writable'=>is_dir($root.'/storage') && is_writable($root.'/storage'),
];
$requirementsOk = !in_array(false, $requirements, true);

function esc(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function runSqlFile(PDO $pdo, string $file): void
{
    require_once dirname(__DIR__).'/classes/SqlScript.php';
    SqlScript::run($pdo,$file);
}

function installPublicError(Throwable $error): string
{
    if ($error instanceof PDOException) {
        error_log('[OPG installer] '.$error->getMessage());
        return 'اتصال یا اجرای دیتابیس ناموفق بود. نام دیتابیس، کاربر، رمز و دسترسی‌ها را بررسی کنید.';
    }
    return $error->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $localTemp = '';
    $lockTemp = '';
    $activatedLocal = false;
    $activatedLock = false;
    $pdo = null;$installHandle=null;
    try {
        $installHandle=fopen($root.'/storage/install.run.lock','c');
        if(!$installHandle||!flock($installHandle,LOCK_EX|LOCK_NB))throw new RuntimeException('نصب دیگری در حال اجراست.');
        if(is_file($lock)||is_file($local))throw new RuntimeException('این نصب قبلاً تکمیل شده است.');
        if (!$requirementsOk) {
            throw new RuntimeException('ابتدا پیش‌نیازهای قرمز را در هاست فعال کنید.');
        }
        $sentToken = (string)($_POST['csrf_token'] ?? '');
        if ($sentToken === '' || !hash_equals((string)$_SESSION['install_csrf'], $sentToken)) {
            throw new RuntimeException('نشست نصب منقضی شده است؛ صفحه را تازه کنید و دوباره تلاش کنید.');
        }

        $host = trim((string)($_POST['db_host'] ?? 'localhost'));
        $port = (int)($_POST['db_port'] ?? 3306);
        $name = trim((string)($_POST['db_name'] ?? ''));
        $user = trim((string)($_POST['db_user'] ?? ''));
        $pass = (string)($_POST['db_pass'] ?? '');
        $adminName = trim((string)($_POST['admin_name'] ?? ''));
        $adminUser = strtolower(trim((string)($_POST['admin_user'] ?? '')));
        $adminPass = (string)($_POST['admin_pass'] ?? '');
        $baseUrl = rtrim(trim((string)($_POST['base_url'] ?? '')), '/');

        if (!preg_match('/^[A-Za-z0-9._:-]{1,255}$/', $host)) {
            throw new RuntimeException('آدرس میزبان دیتابیس نامعتبر است.');
        }
        if ($port < 1 || $port > 65535) {
            throw new RuntimeException('پورت دیتابیس نامعتبر است.');
        }
        if (!preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $name) || $user === '' || str_contains($user, "\0")) {
            throw new RuntimeException('نام دیتابیس یا کاربر دیتابیس نامعتبر است.');
        }
        if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $adminUser)) {
            throw new RuntimeException('نام کاربری مدیر باید ۳ تا ۳۰ نویسه و شامل حروف انگلیسی، عدد یا خط زیر باشد.');
        }
        if (strlen($adminPass) < 10) {
            throw new RuntimeException('رمز مدیر باید حداقل ۱۰ کاراکتر باشد.');
        }
        if (mb_strlen($adminName, 'UTF-8') < 2 || mb_strlen($adminName, 'UTF-8') > 80) {
            throw new RuntimeException('نام نمایشی مدیر باید بین ۲ تا ۸۰ نویسه باشد.');
        }
        if ($baseUrl !== '') {
            $parts = parse_url($baseUrl);
            if (filter_var($baseUrl, FILTER_VALIDATE_URL) === false || !is_array($parts)
                || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http','https'], true)
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
                throw new RuntimeException('آدرس پروژه باید یک URL کامل http یا https و بدون query باشد.');
            }
        }

        $pdo = new PDO(
            "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
            $user,
            $pass,
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
        );

        $usersTable = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users'")->fetchColumn();
        if ((int)$usersTable > 0 && (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
            throw new RuntimeException('این دیتابیس از قبل کاربر دارد. برای جلوگیری از بازنویسی، یک دیتابیس خالی انتخاب کنید.');
        }

        $cookiePath = '/';
        if ($baseUrl !== '') {
            $path = (string)(parse_url($baseUrl, PHP_URL_PATH) ?? '');
            $cookiePath = $path === '' ? '/' : rtrim('/'.ltrim($path, '/'), '/').'/';
        }
        $secret = bin2hex(random_bytes(32));
        $configPhp = "<?php\n"
            ."define('APP_BASE_URL', ".var_export($baseUrl, true).");\n"
            ."define('DB_HOST', ".var_export($host, true).");\n"
            ."define('DB_PORT', ".$port.");\n"
            ."define('DB_NAME', ".var_export($name, true).");\n"
            ."define('DB_USER', ".var_export($user, true).");\n"
            ."define('DB_PASS', ".var_export($pass, true).");\n"
            ."define('APP_SECRET', ".var_export($secret, true).");\n"
            ."define('APP_COOKIE_PATH', ".var_export($cookiePath, true).");\n"
            ."define('APP_TRUST_PROXY', false);\n";

        $localTemp = $root.'/config/.local-'.bin2hex(random_bytes(6)).'.tmp';
        $lockTemp = $root.'/storage/.installed-'.bin2hex(random_bytes(6)).'.tmp';
        if (file_put_contents($localTemp, $configPhp, LOCK_EX) === false) {
            throw new RuntimeException('نوشتن تنظیمات ممکن نشد؛ دسترسی پوشه config را بررسی کنید.');
        }
        chmod($localTemp, 0600);
        if (file_put_contents($lockTemp, 'Installed '.date(DATE_ATOM).PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('نوشتن فایل قفل ممکن نشد؛ دسترسی پوشه storage را بررسی کنید.');
        }
        chmod($lockTemp, 0640);

        foreach ([$root.'/sql/install.sql'] as $sqlFile) {
            runSqlFile($pdo, $sqlFile);
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO users(display_name,username,password_hash,avatar_path,role,is_guest,status,record_visibility,guest_records_visible,last_login_at,created_at,updated_at) VALUES(?,?,?,? ,"super_admin",0,"active","private",1,NOW(),NOW(),NOW())');
        $stmt->execute([$adminName, $adminUser, password_hash($adminPass, PASSWORD_DEFAULT), 'assets/avatars/v3/robot_orbit.svg']);

        if (!rename($localTemp, $local)) {
            throw new RuntimeException('فعال‌سازی فایل تنظیمات ناموفق بود.');
        }
        $activatedLocal = true;
        $localTemp = '';
        if (!rename($lockTemp, $lock)) {
            @unlink($local);
            $activatedLocal = false;
            throw new RuntimeException('فعال‌سازی فایل قفل نصب ناموفق بود.');
        }
        $activatedLock = true;
        $lockTemp = '';
        $pdo->commit();
        session_regenerate_id(true);
        unset($_SESSION['install_csrf']);
        $success = true;
    } catch (Throwable $exception) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($localTemp !== '') {
            @unlink($localTemp);
        }
        if ($lockTemp !== '') {
            @unlink($lockTemp);
        }
        if ($activatedLock) {
            @unlink($lock);
        }
        if ($activatedLocal) {
            @unlink($local);
        }
        $error = installPublicError($exception);
        $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
    } finally {if(is_resource($installHandle)){flock($installHandle,LOCK_UN);fclose($installHandle);}}
}
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>نصب بازی‌های دورهمی آنلاین</title>
  <style>
    *{box-sizing:border-box}body{margin:0;background:#f6f7fc;color:#171936;font-family:Tahoma,"Segoe UI",sans-serif;line-height:1.8}.wrap{max-width:920px;margin:40px auto;padding:20px}.box{background:#fff;border:1px solid #e6e7f0;border-radius:28px;padding:30px;box-shadow:0 20px 60px rgba(45,39,99,.1)}h1{margin:0;font-size:28px}p{color:#666b88}.grid{display:grid;grid-template-columns:1fr 1fr;gap:15px}.full{grid-column:span 2}label{display:grid;gap:7px;font-size:13px;color:#5f647f}input{font:inherit;padding:11px 13px;border:1px solid #d6d9e6;border-radius:12px;outline:0}input:focus{border-color:#6552e8;box-shadow:0 0 0 3px #6552e822}.section{border-top:1px solid #eee;margin-top:22px;padding-top:18px}.btn{border:0;background:linear-gradient(135deg,#7c68f4,#5036d8);color:#fff;border-radius:14px;padding:13px 20px;font:700 14px Tahoma;width:100%;margin-top:20px;cursor:pointer}.btn:disabled{opacity:.45;cursor:not-allowed}.alert{padding:12px 14px;border-radius:12px;margin:15px 0}.error{background:#fff0f2;color:#8d1f35}.success{background:#ecfaf3;color:#12603f}.brand{display:flex;align-items:center;gap:10px;margin-bottom:24px}.mark{width:46px;height:46px;border-radius:15px;background:#6552e8;color:#fff;display:grid;place-items:center;font-size:24px}.checks{display:flex;flex-wrap:wrap;gap:8px}.check{padding:5px 9px;border-radius:999px;background:#edf9f2;color:#176a47;font-size:12px}.check.bad{background:#fff0f2;color:#8d1f35}a{color:#5036d8;font-weight:700}@media(max-width:650px){.wrap{margin:0;padding:12px}.box{padding:20px;border-radius:20px}.grid{grid-template-columns:1fr}.full{grid-column:auto}}
  </style>
</head>
<body><main class="wrap"><section class="box">
  <div class="brand"><span class="mark" aria-hidden="true">🎮</span><strong>بازی‌های دورهمی آنلاین · نسخه ۳</strong></div>
  <?php if ($success): ?>
    <div class="alert success"><strong>نصب کامل با موفقیت انجام شد.</strong><p>دیتابیس، بانک محتوا، حساب مدیر و تنظیمات امن ساخته شدند. نصب‌کننده نیز قفل شده است.</p><a href="../login.php">ورود به سایت</a></div>
  <?php else: ?>
    <h1>راه‌اندازی اولیه</h1>
    <p>یک دیتابیس خالی بسازید و اطلاعات دسترسی و حساب مدیر کل را وارد کنید.</p>
    <div class="checks" aria-label="پیش‌نیازها">
      <?php foreach ($requirements as $key=>$ok): ?><span class="check <?=$ok?'':'bad'?>"><?=esc($key)?>: <?=$ok?'آماده':'نیازمند بررسی'?></span><?php endforeach; ?>
    </div>
    <?php if ($error !== ''): ?><div class="alert error" role="alert"><?=esc($error)?></div><?php endif; ?>
    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?=esc($_SESSION['install_csrf'])?>">
      <div class="section"><h2>دیتابیس</h2><div class="grid">
        <label>DB Host<input name="db_host" value="<?=esc($_POST['db_host']??'localhost')?>" dir="ltr" maxlength="255" required></label>
        <label>DB Port<input type="number" name="db_port" value="<?=esc($_POST['db_port']??3306)?>" min="1" max="65535" dir="ltr" required></label>
        <label>نام دیتابیس<input name="db_name" value="<?=esc($_POST['db_name']??'')?>" dir="ltr" maxlength="64" required></label>
        <label>کاربر دیتابیس<input name="db_user" value="<?=esc($_POST['db_user']??'')?>" dir="ltr" maxlength="128" required></label>
        <label class="full">رمز دیتابیس<input type="password" name="db_pass" dir="ltr" autocomplete="new-password"></label>
      </div></div>
      <div class="section"><h2>مدیر کل</h2><div class="grid">
        <label>نام نمایشی<input name="admin_name" value="<?=esc($_POST['admin_name']??'مدیر کل')?>" maxlength="80" required></label>
        <label>نام کاربری انگلیسی<input name="admin_user" value="<?=esc($_POST['admin_user']??'admin')?>" pattern="[A-Za-z0-9_]{3,30}" dir="ltr" autocomplete="username" required></label>
        <label class="full">رمز عبور مدیر (حداقل ۱۰ کاراکتر)<input type="password" name="admin_pass" minlength="10" autocomplete="new-password" required></label>
      </div></div>
      <div class="section"><label>آدرس کامل پروژه، اختیاری<input name="base_url" value="<?=esc($_POST['base_url']??'')?>" placeholder="https://example.com/games" dir="ltr" inputmode="url"></label></div>
      <button class="btn" <?=$requirementsOk?'':'disabled'?>>نصب کامل پروژه</button>
    </form>
  <?php endif; ?>
</section></main></body></html>
