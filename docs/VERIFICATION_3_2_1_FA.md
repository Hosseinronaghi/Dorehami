# بازبینی و راستی‌آزمایی ۳.۲.۱

**سورس مبنا:** آرشیو `online_party_games_v3_2_0(1).zip`، نه نسخه‌های قدیمی پروژه.

| موضوع گزارش | نتیجه بررسی سورس ۳.۲.۰ | اقدام در ۳.۲.۱ |
|---|---|---|
| Session Lock در Polling | `session_write_close()` موجود | حفظ بدون تغییر |
| Polling ترکیبی | `live_state.php` وضعیت اتاق، پیام و بازی را می‌دهد | کوئری تکراری ChatService در همان مسیر حذف شد |
| Heartbeat حضور | کلاینت هر ~۳۰ ثانیه می‌فرستد | حفظ؛ مستلزم آزمون اتصال ضعیف |
| تراکنش و Idempotency | `FOR UPDATE` و `game_action_requests` موجود، تست Node PASS | حفظ و اجرای مجدد تست |
| Role leakage مافیا/جاسوس | فیلتر `view()` سمت سرور موجود | تست مستقل خروجی مخفی ۱۶ مورد PASS |
| کش خصوصی PWA | فقط استاتیک با پسوندهای مجاز در `sw.js` | حفظ، نسخه Cache به ۳.۲.۱ تغییر کرد |
| تایمر | بر ساعت دستگاه تکیه داشت | نمایش با ساعت یکنواخت همگام‌شده با سرور |
| Cache هوش مصنوعی | کلید وابسته فقط به System/User Prompt | شامل Provider/Model/Task/Schema شد |
| تست تنظیمات فیلم | برای فیلد ناموجود `difficulty` خطا می‌خواست | از `round_time` واقعی استفاده می‌کند |
| صدای WAV | در افکت‌ها محلی و کم‌حجم بود | ۱۲ MP3 سبک برای کلاینت، WAV قدیمی برای سازگاری |
| آواتارهای انسانی | فقط ۲ زن و ۲ مرد | ۸ زن بدون پوشش سر و ۸ مرد، SVG محلی |
| Migration | ثبت `app_db_version` در خود Migration پیش از تکمیل Update | نسخه نهایی فقط بعد از تأیید نصب فایل‌ها در UpdateService ثبت می‌شود |
| Redis/APCu | پشتیبانی واقعی هاست مشخص نیست | هیچ وابستگی جدیدی اضافه نشد |
| AI Moderation همگام | هنوز امکان تأخیر سرویس خارجی وجود دارد | نیازمند Queue/Worker و سیاست شکست؛ اعمال نشده |
| تست چندکاربره/MySQL | دسترسی به نمونه واقعی هاست نداریم | نیازمند Staging |
| Rollback دیتابیس | در UpdateService بازیابی خودکار دیتابیس وجود ندارد | قبل از ارتقا Backup و تست Restore الزامی است |

## تست‌های محلی

- `php -l` برای همه فایل‌های PHP
- `php tests/runtime_regressions.php`: ۲۲ آزمایش
- `php tests/ai_cache_scope.php`: جداسازی مدل‌ها/تسک‌ها
- `php tests/view_privacy.php`: فیلتر نقش‌ها و واژه‌های محرمانه
- `node tests/action_intents.mjs`: جلوگیری از دابل‌کلیک و شناسه تکرار
- `node tests/client_regressions.mjs`: Snapshot اکشن‌ها و Guard فرم
- `node tests/clock_source.mjs`: wiring ساعت سرور
- `node tests/release_static.mjs`: کنترل ساختار، فایل‌های رسانه، SQL تجمیعی، و SHA-256 تک‌فایل‌ها

تمام موارد فوق تست کد/قرارداد هستند و **جایگزین آزمون HTTP واقعی، MariaDB، cPanel/LiteSpeed، اینترنت ضعیف، Safari/iOS و بار هم‌زمان نیستند**.

## نصب

نسخه ۳.۲.۱ را اول روی Subdomain آزمایشی نصب کنید. از فایل‌ها و پایگاه داده بکاپ واقعی بگیرید. بعد از نصب `app_db_version`، لاگ خطا و قابلیت Restore را چک کنید. روی سایت اصلی بدون تست Staging نصب نشود.
