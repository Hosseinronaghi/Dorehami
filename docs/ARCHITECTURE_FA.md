# معماری فنی پروژه

## فناوری‌ها

- PHP 8.1+ (PHP 8.3 پیشنهاد می‌شود)
- MySQL/MariaDB و PDO
- JavaScript بدون Framework
- CSS Responsive و RTL
- AJAX Polling
- PWA Manifest و Service Worker سبک

## هسته مشترک اتاق

همه بازی‌ها از جدول `rooms` و `room_members` استفاده می‌کنند. نوع بازی در `game_slug` ثبت می‌شود و تنظیمات اختصاصی در `settings_json` قرار می‌گیرد.

چرخه اتاق:

```text
waiting → playing → ended
                ↘ paused
```

ویژگی‌های مشترک:

- کد عددی ۶ رقمی اتاق
- توکن دعوت
- نام اتاق
- بازی
- میزبان و جانشین
- عمومی/خصوصی
- قفل و رمز
- ظرفیت
- تماشاگر
- نسخه وضعیت `state_version`

## بروزرسانی زنده

مرورگر عمدتاً `api/live_state.php` را برای اتاق، چت و بازی Poll می‌کند؛ Endpointهای قدیمی‌تر فقط برای سازگاری باقی مانده‌اند. فاصله از جدول `settings` خوانده می‌شود.

مقدار اولیه:

```text
room_polling_interval = 1000
```

برای کاهش ترافیک، `state_version`، Revision جلسه و شناسه آخرین پیام/رویداد ارسال می‌شود. Heartbeat حضور نیز از هر Poll جداست.

## موتور بازی

`GameEngine` وظیفه این موارد را دارد:

- شروع Session
- بارگذاری ماژول مناسب
- قفل تراکنشی وضعیت هنگام Action
- ذخیره JSON State
- پایان Session
- ثبت امتیاز و رتبه
- گذار خودکار مرحله‌های زمان‌دار
- کنترل میزبان/داور و بازسازی نتیجه پس از اصلاح

هر ماژول رابط `GameModuleInterface` را پیاده‌سازی می‌کند:

```php
start(...): array
view(...): array
action(...): array
```

متد `view` اطلاعات محرمانه را برای هر بیننده فیلتر می‌کند؛ مانند نقش جاسوس، نقش مافیا یا کلمه اجراکننده.

## جدول‌های اصلی

- `settings`
- `users`
- `games`
- `rooms`
- `room_members`
- `room_messages`
- `room_events`
- `room_role_requests`
- `game_sessions`
- `game_session_players`
- `game_records`
- `game_adjustments`
- `game_contents`
- `friendships`
- `private_messages`
- `notifications`
- `reports`
- `bad_words`
- `admin_logs`
- `game_action_requests`
- `rate_limits`
- `account_recovery_codes`
- `user_blocks`
- `debug_events`
- `schema_migrations`

## امنیت

- رمزها با `password_hash` ذخیره می‌شوند.
- Queryها Prepared Statement هستند.
- فرم‌ها CSRF Token دارند.
- خروجی HTML Escape می‌شود.
- Login و Chat محدودیت نرخ دارند.
- آپلود تصویر با MIME واقعی بررسی و به WebP تبدیل می‌شود.
- اجرای فایل PHP داخل uploads مسدود است.
- پوشه‌های config، sql و storage با `.htaccess` محافظت می‌شوند.

## توسعه بازی جدید

1. بازی را به `games/config.php` اضافه کنید.
2. رکورد آن را در جدول `games` بسازید.
3. کلاس ماژول را در `games/modules` ایجاد کنید.
4. Mapping را در `GameEngine::module` اضافه کنید.
5. Renderer آن را در `assets/js/game-ui.js` اضافه کنید.
6. آیکون SVG را در `assets/icons/games` قرار دهید.
7. محتوای اولیه را در `sql/seeds.sql` یا پنل مدیریت اضافه کنید.


## صدا و رویداد مرحله

هر تغییر مهم مرحله در State با `sound_event` و `sound_nonce` علامت‌گذاری می‌شود. رابط از `assets/sounds/` فایل سبک مناسب را پخش می‌کند. تنظیم سراسری در جدول `settings` و ترجیح کاربر در LocalStorage نگهداری می‌شود.

## تیم‌ها و آیکون اتاق

تیم‌های قابل‌نام‌گذاری در `settings_json._teams` ذخیره می‌شوند. آیکون انتخابی اتاق در ستون `rooms.room_icon` است. این روش بدون ساخت جدول مجزا برای هر بازی، هسته مشترک را حفظ می‌کند.
