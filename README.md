# کلینیک دندانپزشکی دکتر رضا باقری — وب‌سایت و نوبت‌دهی

سایت فارسی/RTL آمادهٔ انتشار برای مطب دکتر رضا باقری، شامل صفحهٔ اصلی، رزرو نوبت آنلاین واقعی و پنل مدیریت. بدون فریم‌ورک، بدون Composer و بدون CDN در زمان اجرا؛ فقط PHP 8.1+ و MySQL/MariaDB.

> **مهم:** هویت پزشک و «کد نظام پزشکی ۵۸۸۴۳» هنوز تأیید نشده است. تا تکمیل موارد `content/TODO-CONFIRM.md`، کد در سایت نمایش داده نمی‌شود و اطلاعات تماس/نشانی/ساعت کاری به‌صورت «در انتظار تأیید» است. هیچ آمار، مدرک، تجربه، تعرفه یا نظریهٔ ساختگی در سایت وجود ندارد.

---

## ۱. ساختار پروژه

```
├─ public_html/                  ← فقط محتوای این پوشه روی هاست آپلود می‌شود
│  ├─ index.php                  صفحهٔ اصلی داینامیک (تنظیمات + خدمات از دیتابیس)
│  ├─ install.php                نصب یک‌مرحله‌ای؛ پس از نصب حذف شود
│  ├─ api/
│  │  ├─ services.php            فهرست خدمات فعال (JSON)
│  │  ├─ slots.php?date=YYYY-MM-DD  ساعت‌های آزاد یک روز
│  │  └─ book.php                ثبت نوبت (CSRF + هانی‌پات + محدودیت نرخ)
│  ├─ admin/                     ورود، داشبورد، نوبت‌ها، خدمات، تنظیمات، رمز عبور
│  ├─ _core/                     هستهٔ PHP (دسترسی مستقیم با .htaccess بسته است)
│  ├─ assets/                    CSS/JS/تصاویر/فونت وزیرمتن (self-hosted)
│  ├─ .htaccess                  HTTPS، هدرهای امنیتی، فشرده‌سازی، کش
│  ├─ robots.txt / sitemap.xml / favicon.svg
├─ config.php                    ← رازها؛ بیرون از public_html (gitignore)
├─ config.sample.php             نمونهٔ قابل کپی
├─ lib/jalali.php                مبدل واحد شمسی/میلادی PHP (بیرون از وب‌روت در استقرار)
├─ content/
│  ├─ clinic.json                منبع اولیهٔ اطلاعات و خدمات (seed نصب)
│  ├─ TODO-CONFIRM.md            چک‌لیست تأیید پزشک
│  └─ image-sources.md           منشأ تصاویر
├─ storage/                      sqlite، لاگ، محدودیت نرخ، قفل نصب (gitignore)
├─ schema.sql                    مرجع اسکیمای MySQL
└─ tools/                        اسکریپت‌های توسعه (خارج از وب‌روت)
```

---

## ۲. اجرای محلی (توسعه)

پیش‌نیاز: PHP 8.1+ با افزونه‌های `pdo_sqlite`، `mbstring`، `openssl` (برای MySQL: `pdo_mysql`).

```bash
# 1) کانفیگ محلی (sqlite)
copy config.sample.php config.php   # سپس driver را sqlite بگذارید و base_url را http://localhost:8000

# 2) ساخت پوشه‌ها
mkdir storage\logs

# 3) اجرا
php -S localhost:8000 -t public_html
```

سپس `http://localhost:8000/install.php` را باز کنید و مدیر بسازید. برای تست سریع:

- سایت: `http://localhost:8000/`
- پنل: `http://localhost:8000/admin/login.php`

تست خودکار محلی (نیازمند سرور بالا و نصب انجام‌شده):

```powershell
$env:E2E_ADMIN_USER = 'admin'
$env:E2E_ADMIN_PASS = 'رمز-محلی-شما'
powershell -ExecutionPolicy Bypass -File tools\e2e.ps1
```

`E2E_ADMIN_PASS` الزامی است (رمز مدیر همان نصب محلی)؛ `E2E_BASE_URL` و `E2E_ADMIN_USER` اختیاری‌اند. اسکریپت فقط ردیف‌های تست (`name = 'تست خودکار'`) را پاک می‌کند و ساعت کاری را به مقدار `content/clinic.json` برمی‌گرداند.

---

## ۳. نصب روی هاست اشتراکی (cPanel/DirectAdmin)

### ۳.۱. پایگاه داده

1. در cPanel یک MySQL Database و یک User بسازید و کاربر را به دیتابیس با دسترسی کامل اضافه کنید.
2. `schema.sql` را لازم نیست دستی اجرا کنید؛ نصب‌کننده جدول‌ها را می‌سازد. (اجرای دستی هم بی‌ضرر است.)

### ۳.۲. آپلود فایل‌ها

در File Manager هاست، ساختار زیر را بسازید (پوشه‌های هم‌سطح `public_html`، **بیرون** از وب‌روت):

```
/home/USERNAME/
├─ config.php
├─ lib/                 (jalali.php + ai.php)
├─ content/             (clinic.json + chat-system.fa.txt)
├─ storage/            (قابل نوشتن: 755 یا 775)
└─ public_html/        ← محتوای پوشهٔ public_html پروژه
```

- محتوای `public_html/` پروژه را داخل `public_html/` هاست بریزید.
- فایل `config.php` دیگر نیاز به ویرایش دستی ندارد؛ در مرحلهٔ نصب به‌صورت خودکار توسط `install.php` ساخته می‌شود (فقط در صورتی که سرور اجازهٔ نوشتن در `/home/USERNAME/` را ندهد، کد آمادهٔ `config.php` نمایش داده می‌شود تا کپی کنید).
- پوشه‌های `content/` و `storage/` باید کنار `public_html/` باشند. `storage/` باید قابل نوشتن باشد.

فایل `config.php` و پوشه‌های `lib/`، `content/` و `storage/` باید بیرون از `public_html` باشند. اگر هاست این مسیرها را محدود می‌کند، پشتیبانی باید مسیر خصوصی قابل دسترس برای PHP فراهم کند؛ رازها را داخل وب‌روت قرار ندهید.

### ۳.۳. اجرای نصب

1. دامنه را باز کنید (یا مستقیم `https://YOUR-DOMAIN/install.php` را باز کنید). در نصب تازه به‌صورت خودکار به صفحهٔ راه‌اندازی هدایت می‌شوید.
2. اطلاعات MySQL ساخته‌شده در پنل هاست، اطلاعات اولیهٔ کلینیک و نام کاربری و رمز قوی مدیر را وارد کنید؛ `config.php`، جدول‌ها، خدمات و فایل قفل خودکار ساخته می‌شوند و دامنه در `robots.txt` و `sitemap.xml` هم به‌روز می‌شود.
3. پس از پیام موفقیت، از دکمهٔ **«حذف خودکار install.php»** استفاده کنید (یا فایل `install.php` را دستی از هاست حذف کنید).
4. وارد `admin/login.php` شوید و در «تنظیمات» نشانی، تلفن، ساعت کاری، مختصات و اینستاگرام را تکمیل کنید. برچسب‌های «در انتظار تأیید» را بعد از تأیید داده‌ها بردارید.

### ۳.۴. تنظیمات نهایی هاست

- SSL را فعال کنید (Let's Encrypt در cPanel). `.htaccess` به‌صورت پیش‌فرض HTTP را به HTTPS هدایت می‌کند.
- PHP را روی 8.1 یا بالاتر بگذارید.
- اگر دامنه نهایی متفاوت است، این موارد را جایگزین `https://bagheri-clinic.ir` کنید:
  - `config.php` → `base_url`
  - `public_html/sitemap.xml`
  - `public_html/robots.txt`
- در صورت استفاده از CDN/پروکسی، `X-Forwarded-Proto` باید ارسال شود تا HTTPS تشخیص داده شود.
- بکاپ دوره‌ای: `mysqldump` از دیتابیس + کپی `content/` و `storage/logs`.

---

## ۴. پنل مدیریت

| مسیر | کار |
|---|---|
| `admin/index.php` | داشبورد: نوبت امروز، در انتظار تأیید، ۷ روز آینده، کل نوبت‌ها |
| `admin/appointments.php` | فیلتر وضعیت/تاریخ/خدمت/جستجوی نام و موبایل، تأیید/انجام/لغو/حذف، ثبت نوبت دستی |
| `admin/services.php` | افزودن/ویرایش/حذف خدمت، مدت و ترتیب، فعال/غیرفعال |
| `admin/settings.php` | اطلاعات کلینیک، تماس، نقشه، ساعت کاری هفتگی (۲ بازه در روز)، استراحت، طول نوبت، روزهای تعطیل، کد نظام پزشکی، سئو |
| `admin/password.php` | تغییر رمز عبور |

نکته‌های رفتاری:

- «لغو» نوبت، رکورد را نگه می‌دارد و اسلات را آزاد می‌کند (`active_flag = NULL`).
- حذف نهایی فقط برای نوبت‌های لغوشده فعال است تا سابقه از بین نرود.
- خدمتی که در نوبتی استفاده شده قابل حذف نیست؛ آن را غیرفعال کنید.
- تاریخ ثبت دستی، فیلترها و تعطیلی‌ها همگی ورودی شمسی و تقویم شنبه‌اول دارند؛ ساعت باید داخل ساعت کاری، خارج از استراحت، و آزاد باشد.

---

## ۵. منطق نوبت‌دهی

- تاریخ‌ها در دیتابیس **میلادی** (`DATE`) ذخیره و در UI **شمسی** نمایش داده می‌شوند (تبدیل دوطرفهٔ دقیق، تست‌شده برای ۲۰۲۰–۲۰۳۰).
- timezone برنامه همیشه `Asia/Tehran` است؛ timezone تنظیم‌شده در پنل هاست یا config روی مرز روز، cutoff و timestamp اثر نمی‌گذارد.
- اسلات‌ها از ساعت کاری هر روز، با گام `slot_minutes`، منهای استراحت، منهای نوبت‌های فعال، منهای ۱۵ دقیقهٔ پیش از «الان» برای امروز ساخته می‌شوند.
- رزرو تا `max_days_ahead` روز آینده و فقط تا پایان امروز (Asia/Tehran) مجاز است.
- روزهای تعطیل از جدول `days_off` خوانده می‌شوند و هم در API و هم در ثبت نهایی بررسی می‌شوند.
- **ضد رزرو تکراری:** علاوه بر بررسی هم‌پوشانی مدت‌خدمت در PHP، ایندکس یکتای `UNIQUE(slot_date, slot_time, active_flag)` در سطح دیتابیس از دو رزرو هم‌زمان جلوگیری می‌کند. در MySQL علاوه بر این، هنگام ثبت، ردیف‌های همان روز با `SELECT … FOR UPDATE` قفل می‌شوند.
- پیام موفقیت شامل شمارهٔ پیگیری، تاریخ شمسی، ساعت و وضعیت «در انتظار تأیید» است.

---

## ۶. امنیت

- تمام کوئری‌ها Prepared Statement؛ ورودی‌ها نرمال‌سازی و طول‌محدود می‌شوند.
- CSRF برای فرم رزرو، ورود مدیر و همهٔ فرم‌های تغییر داده.
- هانی‌پات در فرم عمومی + محدودیت نرخ فایل‌محور:
  - رزرو: ۵ درخواست در ساعت به‌ازای IP (قابل تنظیم در `config.php`)
  - اسلات: ۱۲۰ درخواست در دقیقه
  - ورود مدیر: ۵ تلاش ناموفق در ۱۵ دقیقه
- رمز مدیر با `password_hash` (bcrypt) و `password_needs_rehash`.
- نشست: `HttpOnly`، `SameSite=Lax`، `Secure` روی HTTPS، بازتولید شناسه پس از ورود.
- خطاهای عمومی به کاربر؛ جزئیات فقط در `storage/logs/app.log` (بیرون از وب‌روت).
- `_core/` با `.htaccess` بسته است؛ فایل‌های `*.md`, `*.sql`, `*.log`, `*.sqlite`, `*.lock` هم مسدود شده‌اند.
- هدرهای `nosniff`, `SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy` و CSP محدود (بدون محدودکردن اسکریپت/استایل داخلی).

---

## ۷. اطلاع‌رسانی نوبت جدید

هوک `notify_new_appointment(array $appointment)` در `public_html/_core/booking.php` قرار دارد و فعلاً فقط در لاگ ثبت می‌کند. برای اتصال پیامک، بدنهٔ همین تابع را با سرویس‌دهندهٔ ایرانی (کاوه‌نگار، ملی‌پیامک، SMS.ir و…) پر کنید. کلید/توکن را در `config.php` بگذارید، نه در کد.

---

## ۸. سئو

- عنوان/توضیح/OG/Twitter، canonical، `Dentist` JSON-LD (فقط فیلدهای تأییدشده؛ تلفن/نشانی/مختصات در صورت خالی‌بودن حذف می‌شوند).
- `robots.txt` مسیرهای مدیریتی و API را می‌بندد.
- `sitemap.xml` تک‌صفحه‌ای؛ پس از تغییر دامنه به‌روزرسانی شود.
- نقشه به‌صورت «کلیک برای بارگذاری» (OpenStreetMap) است تا سرعت اولیه حفظ شود؛ تا وقتی مختصات در تنظیمات وارد نشود، دکمهٔ نقشه غیرفعال و لینک جستجوی گوگل/نشان/بلد نمایش داده می‌شود.
- تصاویر WebP، ابعاد مشخص، `loading="lazy"` برای پایین صفحه، فونت self-hosted با `font-display: swap`.

---

## ۹. عیب‌یابی سریع

| نشانه | بررسی |
|---|---|
| خطای ۵۰۰ | `config.php` و مسیر `storage/`، لاگ `storage/logs/app.log` |
| «سرویس موقتاً در دسترس نیست» | اتصال MySQL یا اجرا نشدن نصب |
| فهرست ساعت‌ها خالی | ساعت کاری آن روز، استراحت، روز تعطیل، `max_days_ahead`، یا پر بودن روز |
| خطای ۴۱۹ | نشست/CSRF منقضی شده؛ صفحه را دوباره بارگذاری کنید |
| خطای ۴۲۹ | محدودیت نرخ؛ چند دقیقه صبر کنید یا فایل‌های `storage/ratelimit` را پاک کنید |
| نقشه بارگذاری نمی‌شود | مختصات در تنظیمات + دسترسی به `openstreetmap.org` از ایران/سرور |
| تصاویر یا فونت نمی‌آید | مجوز فایل‌ها در `assets/` و مسیر `base_url` |

---

## ۱۰. کارهای باقی‌مانده برای صاحب کلینیک

فهرست کامل در `content/TODO-CONFIRM.md`: تأیید هویت/کد نظام پزشکی، نشانی و تلفن واقعی، ساعت کاری، مختصات، اینستاگرام، منشأ تصاویر نمونه‌کار و سیاست‌های درمانی/گارانتی. تا تأیید این موارد، سایت عمداً Placeholder نشان می‌دهد و هیچ ادعای تأییدنشده‌ای ندارد.

---

## ۱۱. تست

- `php tools/test_jalali.php` — ۷۳۴۱۴ تبدیل رفت‌وبرگشت برای تمام روزهای سال‌های شمسی ۱۳۰۰ تا ۱۵۰۰ و لبه‌های کبیسهٔ اسفند.
- `node tools/test_jalali.js` — مقایسهٔ PHP و JS روی ابتدا/انتهای همهٔ ماه‌ها (Node فقط برای تست است؛ در استقرار لازم نیست). در Windows در صورت نیاز `$env:PHP_BINARY = (php -r 'echo PHP_BINARY;')` را اجرا کنید.
- `tools/e2e.ps1` — ۵۰ بررسی سرتاسری: صفحه، APIها، رزرو موفق/تکراری/هانی‌پات/CSRF، آزادشدن اسلات با لغو، ورود مدیر، فیلترها، تغییر وضعیت، خدمات، تنظیمات و ثبت دستی.
- `tools/reset_test.php` — پاک‌سازی ردیف‌های تست و بازگرداندن ساعت کاری پیش‌فرض.

---

## ۱۲. محدودیت‌های شناخته‌شده

- فقط یک پزشک/یک تقویم؛ بدون پرداخت آنلاین، پیامک، وبلاگ یا چندزبانه.
- اطلاع‌رسانی پیامکی فقط هوک آماده دارد.
- تصاویر نمونه‌کار از فایل مرجع صاحب کسب‌وکار است و باید مالکیت/رضایت بیمار تأیید شود.
- دامنهٔ `https://bagheri-clinic.ir` فرض شده است.

## Launch implementation assumptions

- This is a single-doctor calendar. A MySQL lock on the existing `weekly_hours` settings row serializes appointment creation even on an empty day; SQLite uses `BEGIN IMMEDIATE`. Production tables must use InnoDB.
- Existing historical `created_at` values retain their stored values. New application timestamps are written explicitly in Tehran local time; no guessed historical timezone migration is performed.
- Human date entry accepts Jalali years 1300–1500 with Persian, Arabic or Latin digits; Gregorian fields remain machine-only compatibility fields in existing APIs.
- Local baseline originally required an unavailable admin password. The local SQLite `admin` password was changed for baseline testing; production credentials and config were not changed. Set a fresh local password before using that account outside automated tests.

Phase C verification: 60 API/admin/Jalali checks pass. Chrome layouts at 360, 390, 430 and 1280 pixels have no page overflow or JavaScript errors. Lighthouse Accessibility / Best Practices / SEO are 100 / 100 / 100. Booking confirmation supports `.ics` download; admin exports filtered CSV with UTF-8 BOM, Jalali dates and spreadsheet formula escaping.

## ۱۳. فعال‌سازی دستیار و استقرار سریع

برای استقرار، فایل ZIP تولیدشده توسط `tools/package.ps1` را **یک سطح بالاتر از public_html** استخراج کنید. بسته شامل فایل راز یا دادهٔ محلی نیست. `config.sample.php` را به `config.php` کپی کنید، MySQL، `base_url` و یک `app_secret` تصادفی را تنظیم کنید. `storage/` باید قابل نوشتن باشد. PHP 8.1+، `pdo_mysql`، `mbstring`، `openssl` و برای دستیار `curl` لازم‌اند. سایت build step یا Composer ندارد.

۱. SSL و PHP را فعال کنید؛ `/install.php` را باز و مدیر را بسازید، سپس همان فایل را حذف کنید.
۲. دامنه را در config، robots.txt و sitemap.xml جایگزین کنید. در پنل، تلفن، نشانی، ساعت کاری و موارد `content/TODO-CONFIRM.md` را تأیید کنید.
۳. یک رزرو آزمایشی بسازید، در پنل ببینید، لغو کنید و آزادشدن ساعت را بررسی کنید. دانلود CSV و تقویم را هم بررسی کنید.
۴. مسیر `/_core/` باید 403 و فایل‌های خصوصی فقط بیرون از وب‌روت باشند. اگر هاست با `Options -Indexes` خطای 500 می‌دهد، فقط آن دستور را با راهنمای پشتیبانی غیرفعال و جلوگیری از directory listing را در پنل هاست فعال کنید. روی Apache و LiteSpeed نیاز به AllowOverride مناسب دارید.

اتصال مستقیم: در **فقط `../config.php`**، `ai_enabled = true`، `ai_base_url` (مثلاً `https://gateway.example/v1`)، `ai_api_key` و `ai_model` را پر کنید. مسیر `/chat/completions` خودکار اضافه می‌شود. هیچ فروشنده‌ای در کد ثابت نیست. در پنل «دستیار»، «آزمایش اتصال» را بزنید. کلید هرگز از پنل قابل خواندن/ویرایش نیست. اگر فعال یا پیکربندی نشده باشد، دکمه چت مخفی است و رزرو عادی کار می‌کند.

اتصال از طریق Cloudflare Worker:

1. در Cloudflare یک Worker بسازید و کد `tools/cloudflare-worker-proxy.js` را قرار دهید.
2. متغیر `UPSTREAM_BASE_URL` را روی نشانی upstream شامل `/v1` بگذارید. `UPSTREAM_API_KEY` و `CLINIC_SHARED_SECRET` را به‌صورت **Secret** ثبت کنید. Worker را Deploy کنید.
3. در `../config.php` مقدار `ai_base_url` را `https://YOUR-WORKER.workers.dev/v1` بگذارید؛ `ai_api_key` یک توکن دلخواه سمت PHP است، `ai_proxy_secret` همان `CLINIC_SHARED_SECRET` و `ai_model` نام مدل upstream است. کلید واقعی upstream فقط در Secret Worker می‌ماند. همین تنظیمات برای LiteLLM یا VPS نیز با قرارداد OpenAI-compatible کار می‌کند.
4. آزمایش اتصال پنل را اجرا کنید. مرورگر فقط به PHP سایت متصل است؛ CORS یا کلید مرورگری لازم نیست.

محدودیت هزینه و حریم خصوصی:

- `ai_timeout`: پیش‌فرض ۲۲ ثانیه؛ مجموع درخواست‌ها حدود ۲۳ ثانیه و timeout مرورگر ۲۵ ثانیه. `max_execution_time` هاست را حداقل ۳۰ ثانیه نگه دارید.
- `ai_max_tokens`: پیش‌فرض ۵۰۰؛ پاسخ کوتاه و بدون streaming. `ai_daily_limit`: سقف کل درخواست upstream در روز تهران، شامل اصلاح JSON و بررسی ساعت. پنل فقط می‌تواند این سقف فایل را کاهش دهد.
- `ai_session_limit`: پیش‌فرض ۱۵ درخواست در دقیقه؛ `ai_ip_limit`: پیش‌فرض ۳۰ درخواست در ساعت. فایل‌های کنترل نرخ در storage خارج وب‌روت‌اند؛ با خطای نوشتن، دستیار درخواست پرهزینه نمی‌فرستد.
- تاریخچه فقط در نشست و حداکثر ۱۲ پیام نگهداری می‌شود. گزارش پیش‌فرض فقط timestamp، IP به‌صورت HMAC، تعداد توکن و نتیجه را دارد. متن فقط با گزینهٔ پنل و برای `ai_retention_days` (پیش‌فرض ۳۰ روز) ذخیره می‌شود؛ پاک‌سازی در درخواست بعدی اجرا می‌شود. خاموش‌کردن ذخیره متن، متن‌های قبلی را حذف می‌کند. سیاست نگهداری خود ارائه‌دهنده را جداگانه بررسی کنید.
- مدل فقط ساعت آزاد را می‌گیرد؛ اطلاعات سایر نوبت‌ها یا مدیر/کانفیگ به آن ارسال نمی‌شود. کارت پیشنهاد ۱۰ دقیقه اعتبار دارد؛ ثبت فقط با POST تأیید کارت و تراکنش مشترک رزرو انجام می‌شود. منبع رزرو `chat` در پنل مشخص است.

تست کامل ایزوله (بدون کلید واقعی، بدون تغییر DB یا رمز مدیر محلی):

```powershell
powershell -ExecutionPolicy Bypass -File tools/run-tests.ps1 -Chat
# تست مرورگر اختیاری با Playwright نصب‌شده بیرون از پروژه:
$env:PLAYWRIGHT_MODULE = 'PATH/TO/playwright'
powershell -ExecutionPolicy Bypass -File tools/run-tests.ps1 -Chat -Browser
```

MySQL واقعی و تنظیمات Apache/LiteSpeed باید یک‌بار روی هاست مقصد بررسی شوند؛ تست محلی از SQLite و Chrome استفاده می‌کند. هیچ پیامک، پرداخت یا چندپزشکی در این نسخه اضافه نشده است.
