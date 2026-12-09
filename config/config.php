<?php
declare(strict_types=1);

const APP_NAME = 'بازی‌های دورهمی آنلاین';
const APP_VERSION = '3.3.0-rc2';
const APP_TIMEZONE = 'Asia/Tehran';
const APP_DEBUG = false;
const DB_CHARSET = 'utf8mb4';
const PASSWORD_MIN_LENGTH = 10;

$local = __DIR__ . '/local.php';
if (is_file($local)) {
    require $local;
}

defined('APP_BASE_URL') || define('APP_BASE_URL', '');
defined('DB_HOST') || define('DB_HOST', 'localhost');
defined('DB_PORT') || define('DB_PORT', 3306);
defined('DB_NAME') || define('DB_NAME', 'online_party_games');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');
// A predictable secret is worse than no secret. The installer always writes a
// random 256-bit value; installed sites without one are rejected by bootstrap.
defined('APP_SECRET') || define('APP_SECRET', '');
defined('APP_COOKIE_PATH') || define('APP_COOKIE_PATH', '/');
defined('APP_TRUST_PROXY') || define('APP_TRUST_PROXY', false);
defined('APP_SESSION_IDLE_TTL')||define('APP_SESSION_IDLE_TTL',7*86400);
defined('APP_SESSION_MAX_TTL')||define('APP_SESSION_MAX_TTL',30*86400);

date_default_timezone_set(APP_TIMEZONE);
