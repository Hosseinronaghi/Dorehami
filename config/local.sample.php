<?php
// این فایل را با نام local.php ذخیره کنید.
define('APP_BASE_URL', 'https://example.com/games');
define('DB_HOST', 'localhost');
define('DB_PORT', 3306);
define('DB_NAME', 'cpanel_database');
define('DB_USER', 'cpanel_user');
define('DB_PASS', 'strong-password');
// یک Secret تصادفی حداقل ۳۲ بایت/۶۴ کاراکتر hex بسازید؛ نصب‌کننده وب آن را خودکار تولید می‌کند.
define('APP_SECRET', 'REPLACE_WITH_64_CHAR_RANDOM_HEX_SECRET');
define('APP_COOKIE_PATH', '/games/');
// فقط پشت Proxy/CDN کنترل‌شده و پس از بستن دسترسی مستقیم Origin روشن شود.
define('APP_TRUST_PROXY', false);

// Staging only: expose query count without SQL text. Leave false in production.
define('APP_QUERY_PROFILE', false);
