# راهنمای نصب نسخه ۳.۰.۰ روی cPanel

## پیش‌نیازها

PHP 8.1 یا جدیدتر و افزونه‌های زیر را فعال کنید:

```text
pdo_mysql, mbstring, json, openssl, gd, fileinfo, zip, session
```

برای قابلیت اختیاری هوش مصنوعی، `curl` و دسترسی HTTPS خروجی نیز لازم است. MySQL 8 یا MariaDB سازگار با JSON و InnoDB پیشنهاد می‌شود.

## نصب تازه

1. ZIP را مستقیم در ریشه دامنه یا زیردایرکتوری دلخواه Extract کنید.
2. در cPanel یک دیتابیس خالی و کاربر بسازید و `ALL PRIVILEGES` همان دیتابیس را بدهید.
3. این مسیرها باید برای PHP قابل نوشتن باشند:

```text
config/
storage/
storage/cache/
storage/logs/
uploads/
```

معمولاً مجوز 755 کافی است؛ فقط در صورت نیاز 775 استفاده کنید و مجوز 777 ندهید.

4. آدرس `https://example.com/install/` را باز کنید.
5. مشخصات دیتابیس، مدیر کل و آدرس کامل پروژه را وارد کنید.
6. پس از پیام موفقیت، وارد `/admin/` یا `/manage.php` شوید و «تست سرور» را اجرا کنید.

نصاب فقط روی دیتابیس بدون کاربر اجرا می‌شود، `APP_SECRET` تصادفی می‌سازد و پس از موفقیت با فایل `storage/installed.lock` غیرفعال می‌شود.

## نصب دستی

برای محیطی که نصب گرافیکی ممکن نیست:

1. `sql/install.sql` را در دیتابیس خالی Import کنید.
2. `config/local.sample.php` را به `config/local.php` کپی کنید.
3. اطلاعات DB، `APP_BASE_URL` و یک `APP_SECRET` تصادفی حداقل ۳۲ کاراکتری تنظیم کنید.
4. فایل `storage/installed.lock` را بسازید.
5. یک مدیر کل را با Password Hash معتبر مستقیماً در دیتابیس ایجاد کنید.

نصب گرافیکی امن‌تر و کم‌خطاتر است.

## ارتقا از ۲.۳.۱

1. Backup کامل دیتابیس و فایل‌ها تهیه کنید.
2. ZIP را از «مدیریت → به‌روزرسانی» بارگذاری کنید.
3. به‌روزرسان فایل‌ها و Manifest را بررسی، فایل‌های فعلی را Backup و مهاجرت دیتابیس را اجرا می‌کند.
4. `config/local.php` و محتویات `uploads/` و `storage/` حفظ می‌شوند.
5. بعد از ارتقا، Cache میزبان/CDN و داده سایت یا Service Worker مرورگر را پاک کنید.

اگر نسخه فعلی پایین‌تر از ۲.۳.۱ است، ابتدا به ۲.۳.۱ ارتقا دهید. تغییرات دیتابیس افزایشی‌اند و Rollback خودکار فایل‌ها، دیتابیس را Downgrade نمی‌کند؛ Backup را نگه دارید.

## Cron و Cache

فایل پاک‌سازی را هر ۱۵ دقیقه اجرا کنید:

```cron
*/15 * * * * /usr/local/bin/php -q /home/USER/public_html/cron/cleanup.php >/dev/null 2>&1
```

Full-page cache را برای مسیرهای زیر غیرفعال کنید:

```text
/api/*
/admin/*
/room.php
/private_chat.php
/messages.php
/notifications.php
```

## تنظیم Proxy

اعتماد به `X-Forwarded-For` تنها وقتی فعال شود که:

- سایت پشت Reverse Proxy یا CDN کنترل‌شده باشد؛
- دسترسی مستقیم کاربران به Origin بسته شده باشد؛
- در `config/local.php` مقدار `APP_TRUST_PROXY` برابر `true` باشد؛
- گزینه متناظر فقط توسط مدیر کل فعال شود.

## خطاهای رایج

- `could not find driver`: افزونه `pdo_mysql` فعال نیست.
- آپلود آواتار ناموفق: `gd` یا `fileinfo` فعال نیست یا `uploads/` قابل نوشتن نیست.
- پنل `/admin/` باز نمی‌شود: مسیر `/manage.php` را امتحان و `admin/.htaccess` و Error Log را بررسی کنید.
- AI پاسخ نمی‌دهد: `curl`، DNS، API Key، Model و HTTPS Endpoint را بررسی کنید؛ هسته بازی بدون AI کار می‌کند.
- بازی‌ها دیر همگام می‌شوند: Full-page cache را خاموش و Polling آرام را از تنظیمات افزایش دهید.
