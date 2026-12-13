# نقشهٔ پروژه — کلینیک دندانپزشکی باقری

آخرین تطبیق با کد: ۲۰۲۶-۱۲-۱۳ · نسخهٔ فعلی: `1.3.1` در [version.json](version.json)

این سند راهنمای معماری و محل تغییر کد است. مسیرهای سایت و ارتباط رابط با API در [SITE_MAP.md](SITE_MAP.md)، دستور کار ایجنت‌ها در [AGENTS.md](AGENTS.md)، راه‌اندازی در [README.md](README.md) و شواهد استقرار در [HOSTING-VERIFICATION.md](HOSTING-VERIFICATION.md) هستند. تاریخ این سند به معنی اجرای دوبارهٔ تست‌ها نیست.

## معماری و اجرا

- PHP 8.1+، PDO، MySQL/MariaDB با InnoDB در تولید و SQLite در توسعه/تست؛ HTML/CSS/JavaScript ساده، فارسی و RTL.
- برنامه build step، Composer، فریم‌ورک یا وابستگی Node در زمان اجرا ندارد. Node/Playwright فقط در ابزارهای توسعه استفاده می‌شوند.
- فقط `public_html/` وب‌روت است؛ `config.php`، `lib/`، `content/` و `storage/` کنار آن و بیرون وب‌روت قرار می‌گیرند. آپلود تنها پوشهٔ عمومی برای نصب کامل کافی نیست.
- دامنهٔ پیش‌فرض `https://baghericlinic.com/` است. تنظیمات دامنه در config، robots و XML sitemap باید هماهنگ بمانند.
- فونت‌ها، تصاویر و Leaflet محلی‌اند؛ کاشی‌های نقشه، سرویس OTP و upstream دستیار می‌توانند اتصال خارجی داشته باشند.

## درخت فایل‌های مؤثر

```text
public_html/
  index.php                  صفحهٔ اصلی، فرم رزرو، پنجرهٔ بیمار و ورودی دستیار
  install.php                نصب چهارمرحله‌ای با توکن خصوصی؛ پس از نصب حذف می‌شود
  .htaccess                  HTTPS، منع مسیرهای خصوصی، هدرها و کش فایل‌های ثابت
  robots.txt, sitemap.xml     سیاست خزش و URL عمومی قابل ایندکس
  favicon.svg
  api/                       هفت endpoint؛ جزئیات در SITE_MAP.md
  admin/                     نوبت‌ها، خدمات، تنظیمات، دستیار، به‌روزرسانی و احراز هویت
  _core/
    bootstrap.php            مسیرها، config، قفل updater، timezone، نشست و بارگذاری هسته
    db.php                   اتصال PDO، تشخیص driver و آماده‌بودن دیتابیس
    helpers.php              escape، CSRF، JSON، محدودیت نرخ، تلفن و لاگ
    settings.php             تنظیمات دیتابیس با fallback به clinic.json
    site_content.php         ویرایش امن متن، مخفی‌کردن بخش‌ها و آپلود تصاویر
    booking.php              اعتبارسنجی، ساعت آزاد، تراکنش رزرو و تغییر وضعیت
    otp.php                  سرویس OTP، نشست بیمار، فهرست و لغو نوبت‌های بیمار
    auth.php                 نشست مدیر، ورود، throttle و الزام POST/CSRF
    admin_layout.php         پوسته، ناوبری، پیام‌ها و نشان وضعیت پنل
  assets/
    css/style.css            رابط عمومی، رزرو، حساب بیمار و نقشه
    css/admin.css            پنل و رابط نصب
    css/chat.css             رابط دستیار؛ بارگذاری هنگام بازشدن چت
    js/main.js               منو، انیمیشن، گالری، نقشه و بارگذاری تنبل دستیار
    js/booking.js            انتخاب تاریخ/ساعت، OTP فرم، ثبت و خروجی تقویم
    js/patient.js            پنجرهٔ بیمار، همگام‌سازی ورود و فهرست نوبت‌ها
    js/chat.js               گفت‌وگو، کارت پیشنهاد و تأیید رزرو
    js/jalali.js             تبدیل تاریخ و ابزارهای تقویم مشترک
    js/admin.js              تقویم و کنترل‌های پنل
    js/install.js            مراحل و بررسی‌های نصب
    js/updates.js            بارگذاری بسته و عملیات updater
    img/, fonts/             تصاویر و فونت‌های Vazirmatn
    vendor/leaflet/           کتابخانهٔ نقشه و آیکون‌های محلی
lib/
  jalali.php                 تبدیل و نمایش تاریخ شمسی در PHP
  ai.php                     تنظیمات، context، درخواست مدل، قرارداد پاسخ و ثبت مصرف
  maintenance.php            قفل درخواست‌ها و پاسخ 503 هنگام اعمال به‌روزرسانی
  update.php                 اعتبارسنجی ZIP، stage، backup، apply، rollback و recovery
  migrations.php             مهاجرت‌های SQL ترتیبی با checksum
  update-public.pem          کلید عمومی اعتبارسنجی انتشار
content/
  clinic.json                دادهٔ اولیهٔ نصب و fallback؛ جایگزین تنظیمات زنده نیست
  chat-system.fa.txt         دستور سیستمی دستیار
  TODO-CONFIRM.md             اطلاعات نیازمند تأیید صاحب کلینیک
  image-sources.md           منشأ و وضعیت تأیید تصاویر
tools/                       تست، fixture، mock، بسته‌بندی و بررسی انتشار
schema.sql                   مرجع اسکیمای MySQL؛ ساخت جدول‌ها در نصب هم پیاده‌سازی شده
config.sample.php            مرجع گزینه‌های تنظیمات؛ بدون راز واقعی
config.php                   تنظیمات خصوصی محلی؛ gitignored
storage/                     دیتابیس محلی، لاگ، نشست/محدودیت نرخ، قفل و backupهای updater
_build/                      خروجی انتشار، گزارش‌ها، کپی‌های موقت و پروژه‌های ویدیو؛ منبع برنامه نیست
bagheri-clinic.html           مرجع اولیهٔ طراحی؛ gitignored و خارج استقرار
```

## چرخهٔ درخواست و منبع داده

ورودی‌های PHP هسته را از `public_html/_core/bootstrap.php` می‌گیرند. bootstrap ریشه‌ها و نسخه را تعیین می‌کند، config خصوصی را می‌خواند، قفل نگهداری را بررسی می‌کند، timezone را روی `Asia/Tehran` می‌گذارد و نشست و توابع مشترک را آماده می‌کند. `lib/ai.php` و `lib/update.php` در مسیرهای مربوط به خود بارگذاری می‌شوند.

`setting()` ابتدا جدول `settings` را می‌خواند؛ اگر مقدار موجود نباشد از `content/clinic.json` و سپس مقدار پیش‌فرض استفاده می‌کند. خدمات فعال از دیتابیس خوانده می‌شوند؛ دادهٔ JSON برای seed/fallback است. تغییر JSON به‌تنهایی مقدار ذخیره‌شدهٔ پنل در دیتابیس نصب‌شده را عوض نمی‌کند. `config.php` محل driver، مسیرهای خصوصی، رازها و تنظیمات اتصال سرویس‌هاست؛ کلیدهای واقعی را در مستندات یا رابط عمومی نگذارید.

## جریان‌های اصلی و قواعد مشترک

### میز کار و دستیار اپراتور — نسخهٔ ۱.۳

داشبورد صف تماس و درخواست‌های دارای ساعت را جدا می‌کند؛ درخواست‌های pending گذشته نیز برای پیگیری باقی می‌مانند. فیلترهای `work=calls/review` در نوبت‌ها، CSV و صفحه‌بندی حفظ می‌شوند. نوبت تأییدشده دکمهٔ «انجام شد» دارد. تعیین ساعت درخواست روز از ساعت‌های واقعی آزاد و مدت خدمت استفاده می‌کند. `GET admin/appointments.php?action=slots&date_fa=...&service_id=...` فقط پس از احراز مدیر، ساعت‌های آزاد با قواعد admin را برای ثبت دستی می‌دهد؛ ثبت نهایی دوباره زیر mutex بررسی می‌شود.

`POST admin/operator.php` با نشست مدیر، CSRF و محدودیت نرخ، `overview/help/appointment/message` را می‌پذیرد. صف و کارت‌ها از دیتابیس و هستهٔ ساعت آزاد می‌آیند؛ مدل فقط راهنما تولید می‌کند و ابزار نوشتن ندارد. لینک‌ها به فرم موجود می‌روند و تغییر با POST همان فرم انجام می‌شود. برای درخواست انتخابی فقط تاریخ شمسی، خدمت، وضعیت و ساعت آزاد به مدل می‌رود؛ نام/تلفن/یادداشت پرونده خارج نمی‌شود. پیام آزاد شماره‌زدایی می‌شود اما نباید اطلاعات حساس داشته باشد. اتصال و سقف مصرف با دستیار عمومی مشترک است؛ متن پیام‌های اپراتور در گزارش مصرف ثبت نمی‌شود. در نبود اتصال، راهنمای داخلی و صف کار می‌کند. رابط در `_core/operator_widget.php` و `assets/js/operator.js` و تست در `tools/operator-browser.cjs` است.

تنظیمات و محتوا ناوبری بخش‌ها، نوار ذخیره و هشدار خروج با تغییر ذخیره‌نشده دارند. ویرایش متن قابلیت جستجو دارد؛ خطای آپلود انتخاب‌های متنی را حفظ می‌کند. ذخیرهٔ تنظیمات/خدمت تراکنشی است و بازه‌های هفتگی متداخل رد می‌شوند. جداول عملیاتی موبایل به کارت با برچسب ستون تبدیل می‌شوند.

### رزرو

`index.php` → `booking.js` → `api/slots.php` → `slots_for_date()` → انتخاب کاربر → `api/book.php` → `create_appointment()` → جدول `appointments`.

در نسخهٔ ۱.۲ تنظیم `booking_mode=day` انتخاب ساعت بیمار را حذف می‌کند. درخواست از `create_appointment()` می‌گذرد، با وضعیت pending، `active_flag=NULL` و مقدار داخلی رزروشدهٔ `24:00` ذخیره می‌شود؛ API و رابط به‌جای آن «هماهنگی تلفنی توسط منشی» نشان می‌دهند. این مقدار خارج از ساعت معتبر رزرو است و با نیمه‌شب تداخل ندارد. `schedule_day_request()` در تراکنش و با همان mutex ساعت واقعی آزاد را ثبت و تأیید می‌کند. لغو بیمار، CSV و داشبورد این حالت را پشتیبانی می‌کنند؛ تغییر حالت تنظیمات، درخواست‌های قبلی را تبدیل نمی‌کند.

`admin/content.php` متن‌های نمایشی استخراج‌شده از قالب را با کلید SHA-256 متن اصلی در تنظیم `site_content` ذخیره می‌کند. callback خروجی `site_customize_html()` فقط متن escape‌شده، مسیر تصویر مجاز و نمایش بخش‌های مشخص را اعمال می‌کند؛ script/style/svg دست‌نخورده می‌مانند. عنوان و توضیح هیرو تنظیم مستقل دارند. عنوان خدمات در جدول services، توضیح/تصویرشان در `service_description_ID` و `service_image_ID` است. آپلودهای JPG/PNG/WebP با بررسی MIME/ابعاد/حجم به `public_html/uploads/site/` می‌روند و updater آن‌ها را حفظ می‌کند. ترتیب یا افزودن بخش دلخواه از قالب PHP انجام می‌شود.

- ساعت آزاد از ساعت کاری، استراحت، تعطیلی، بازهٔ رزرو، مدت کامل خدمت، نوبت‌های فعال و حداقل ۱۵ دقیقه فاصله برای امروز محاسبه می‌شود.
- ثبت نهایی در تراکنش دوباره بررسی می‌شود. MySQL ردیف تنظیمات `weekly_hours` را برای سری‌کردن ثبت‌ها قفل می‌کند؛ SQLite از `BEGIN IMMEDIATE` استفاده می‌کند. ایندکس یکتای ساعت، محافظ نهایی رزرو هم‌زمان است.
- رزرو عمومی و دستیار محدودیت تاریخ دارند؛ مدیر می‌تواند تاریخ گذشته را ثبت کند. قواعد ساعت کاری و تداخل همچنان باید رعایت شوند.
- لغو `active_flag` را `NULL` می‌کند؛ حذف نهایی در پنل محدود به نوبت لغوشده است.
- تاریخ ذخیره‌سازی/API میلادی است؛ ورود انسانی و نمایش شمسی‌اند. PHP و JS مبدل مشترک متناظر دارند؛ منطق تبدیل جدید و موازی نسازید.
- `notify_new_appointment()` فعلاً فقط لاگ می‌نویسد؛ ارسال کد OTP با اطلاع‌رسانی نوبت متفاوت است.

### بیمار و OTP

`booking.js` و `patient.js` → `otp-send.php` / `otp-verify.php` → `_core/otp.php` → سرویس پیامک و نشست تأییدشده. `patient-appointments.php` فقط نوبت‌های شمارهٔ همان نشست را در صفحه‌های ۲۰تایی می‌دهد. حساب بیمار جدول کاربران محلی جدا ندارد.

ورود/خروج شناسهٔ نشست و CSRF را تازه می‌کند. اگر OTP الزامی باشد، نبود cURL یا خطای سرویس آن را اختیاری نمی‌کند. بیمار فقط نوبت آینده با وضعیت `pending` متعلق به شمارهٔ خود را می‌تواند لغو کند؛ مالکیت و وضعیت در UPDATE هم بررسی می‌شوند.

### دستیار

`main.js` هنگام اولین بازشدن، `chat.js` و `chat.css` را بارگذاری می‌کند. `api/chat.php` از `lib/ai.php`، دستور `content/chat-system.fa.txt` و اطلاعات مجاز کلینیک استفاده می‌کند. upstream با قرارداد OpenAI-compatible (شامل GapGPT) از پنل دستیار یا fallback فایل خصوصی تعیین می‌شود. `ai_key_encrypted` کلید AES-256-GCM رمزگذاری‌شده با app_secret است؛ کلید به مرورگر بازگردانده نمی‌شود. proxy اختیاری در `tools/cloudflare-worker-proxy.js` است. context شیوهٔ رزرو فعال را به مدل می‌دهد.

پیشنهاد مدل به‌تنهایی رزرو نمی‌سازد: کارت موقت، تأیید صریح کاربر، بررسی OTP در حالت الزامی و همان `create_appointment()` لازم‌اند. کارت ۱۰ دقیقه معتبر است و منبع نوبت `chat` ثبت می‌شود. مصرف در `ai_usage`، تاریخچه در نشست و متن لاگ فقط طبق تنظیمات نگهداری می‌شود.

### نصب و به‌روزرسانی

`install.php` توکن خصوصی `BAGHERI_INSTALL_TOKEN` یا `install_token` را قبل از ساخت مدیر می‌خواهد؛ config، جدول‌ها، seed و قفل نصب را ایجاد و دامنهٔ robots/sitemap را تنظیم می‌کند. پس از نصب، فایل نصب و توکن حذف می‌شوند. جزئیات در README است.

`admin/updates.php` + `updates.js` → `lib/update.php`: بررسی امضا و hash → stage خصوصی → پشتیبان فایل‌ها و کل دیتابیس → حالت نگهداری → جایگزینی و SQL migration → پایان یا rollback. journal خصوصی امکان بازیابی عملیات قطع‌شده را فراهم می‌کند. `maintenance.php` درخواست‌های عادی را هنگام عملیات متوقف می‌کند.

نسخهٔ ۱.۳.۱ ورود مدیر را در نگهداری باز نگه می‌دارد و پس از ورود مستقیم به updates هدایت می‌کند. صفحهٔ عمومی 503 فارسی با مسیر بررسی مجدد و ورود مدیر دارد. `diagnostics.jsonl` خصوصی، شروع/پایان هر فایل، مراحل، محدودیت PHP و shutdown قابل ثبت را نگه می‌دارد؛ kill سخت ممکن است shutdown را اجرا نکند. دانلود `GET admin/updates.php?action=diagnostics&id=...` فقط برای مدیر است و job عمومی و رویدادهای فنی بدون config/backup/دادهٔ بیمار را می‌دهد. پنل پس از reload آخرین job را نمایش می‌دهد. برای ارتقای ۱.۲/۱.۳، بستهٔ آماده‌سازی updater را قبل از ZIP رسمی اعمال کنید تا اجرای اول نیز اصلاح شود؛ دستور در releases/README.md است.

config، storage، uploads، تصاویر موجود، محتوای اختصاصی clinic.json، دامنهٔ robots/sitemap و کلید عمومی فعلی طبق قواعد updater حفظ می‌شوند؛ نصب‌کنندهٔ حذف‌شده دوباره ساخته نمی‌شود. تغییر migration اعمال‌شده مجاز نیست؛ migration تازه با شناسهٔ افزایشی اضافه کنید.

## داده‌ها

| جدول | نقش و قید مهم |
|---|---|
| `services` | عنوان، مدت، فعال‌بودن و ترتیب خدمت |
| `appointments` | بیمار، خدمت، تاریخ/ساعت، وضعیت، `active_flag`، منبع و timestamp؛ `UNIQUE(slot_date, slot_time, active_flag)` |
| `settings` | `skey` / `svalue`؛ تنظیمات کلینیک، نوبت‌دهی و بخش مجاز دستیار |
| `days_off` | تاریخ میلادی تعطیلی و دلیل |
| `admins` | نام کاربری یکتا و hash رمز |
| `login_attempts` | محدودیت تلاش ورود مدیر |
| `ai_usage` | مصرف، نتیجه، IP به‌شکل HMAC و متن اختیاری |
| `schema_migrations` | شناسه، checksum و زمان اجرای مهاجرت |
| `system_meta` | metadata داخلی سیستم |

مرجع اولیه `schema.sql` است؛ هنگام تغییر schema، ساخت جدول در installer، fixtureهای مرتبط و مهاجرت انتشار را هم بررسی کنید. فایل SQLite یا backup محلی مرجع کد نیست.

## برای هر کار از کجا شروع کنیم؟

| کار | نقطهٔ شروع | بررسی مرتبط |
|---|---|---|
| متن، چیدمان و گالری | `public_html/index.php`، `assets/css/style.css`، `assets/js/main.js` | مرورگر در موبایل/دسکتاپ؛ منشأ تصاویر در content |
| دادهٔ اولیه و اطلاعات تأییدنشده | `content/clinic.json`، `content/TODO-CONFIRM.md` | تفاوت seed و دادهٔ زندهٔ پنل |
| زمان‌بندی و تداخل رزرو | `_core/booking.php`، `api/book.php`، `api/slots.php`، `booking.js` | `test_booking.php`، E2E و تست تاریخ |
| تاریخ شمسی | `lib/jalali.php`، `assets/js/jalali.js` | تست PHP و JS و `test_dates.php` |
| ورود و نوبت‌های بیمار | `_core/otp.php`، APIهای OTP/بیمار، `patient.js` | `run-tests.ps1 -PatientOnly`؛ mock پیامک |
| احراز هویت مدیر و CSRF | `_core/auth.php`، `_core/helpers.php`، صفحات admin | `run-tests.ps1 -SecurityOnly` |
| دستیار | `lib/ai.php`، `api/chat.php`، `chat.js`، prompt و `admin/ai.php` | `run-tests.ps1 -ChatOnly -Chat` |
| نصب، updater و انتشار | `install.php`، `lib/update.php`، `lib/migrations.php`، `tools/release.php` | تست امنیت/بازیابی و تست مرورگر مربوطه |
| SEO و دامنه | metadata در `index.php`، `sitemap.xml`، `robots.txt`، config خصوصی | canonical، XML و هماهنگی دامنه |

مسیرهای کوتاه `_core/` و `assets/` در جدول نسبت به `public_html/` هستند.

## اجرای توسعه و اعتبارسنجی

راه‌اندازی محلی و توکن نصب در README آمده است. سرور توسعه:

```powershell
php -S localhost:8000 -t public_html
```

مسیر پیشنهادی تست، runner ایزوله است؛ config، دیتابیس و سرویس‌های mock جدا می‌سازد:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File tools/run-tests.ps1 -SecurityOnly
powershell -NoProfile -ExecutionPolicy Bypass -File tools/run-tests.ps1 -PatientOnly
powershell -NoProfile -ExecutionPolicy Bypass -File tools/run-tests.ps1 -Chat -Browser
php tools/test_jalali.php
node tools/test_jalali.js
```

`-SecurityOnly` در کد فعلی هر سه مجموعهٔ rate limit، phase1 و updater را اجرا می‌کند. `-Browser` به Node/Playwright بیرون پروژه و در صورت نیاز متغیر `PLAYWRIGHT_MODULE` نیاز دارد. runner اصلی از پورت‌های 8010، 8011 و 8012 استفاده می‌کند. اسکریپت‌های PHP وابسته به fixture را بدون بررسی پیش‌نیازشان مستقل اجرا نکنید. `e2e.ps1` و `reset_test.php` داده/تنظیمات محیط هدف را تغییر می‌دهند؛ برای تست معمول runner ایزوله را انتخاب کنید.

`tools/test-installer.ps1` و `tools/test-updater.ps1` سفرهای مرورگری مستقل‌اند. `tools/test-linux.sh` محیط موقت Apache/MariaDB می‌سازد؛ نیازمند ماشین Linux آزمایشی و مجوز مناسب است. نتیجهٔ قدیمی تست‌ها در HOSTING-VERIFICATION ثبت شده؛ موفقیت محلی تضمین تنظیمات هاست مقصد نیست.

بستهٔ انتشار با `tools/package.ps1` و `tools/release.php` ساخته و با `tools/verify-release.php` بررسی می‌شود. نسخه در `version.json` است؛ کلید خصوصی انتشار و ZIPها در Git یا مستندات قرار نمی‌گیرند. تغییر صرف مستندات نیازمند افزایش نسخه یا ساخت ZIP نیست.

## موارد باز

برای تکرار صرف رابط پس از موفقیت تست‌های هسته، `tools/run-tests.ps1 -InterfaceOnly -Chat -Browser` fixture تازه می‌سازد و تست‌های مرورگر، اپراتور، بیمار، نصب و updater را اجرا می‌کند؛ جایگزین اجرای امنیت/هسته در انتشار نیست.

- تأیید اطلاعات واقعی، کد نظام پزشکی، تصاویر و ادعاها توسط مالک طبق `content/TODO-CONFIRM.md`.
- اتصال هوک اطلاع‌رسانی نوبت به ارائه‌دهندهٔ انتخابی؛ OTP بیمار از قبل پیاده‌سازی شده است.
- بررسی تنظیمات هاست مقصد، SSL، MySQL و دریافت واقعی SMS طبق HOSTING-VERIFICATION.
- برنامه یک پزشک/یک تقویم دارد؛ پرداخت، چندپزشکی و وبلاگ پیاده‌سازی نشده‌اند.

با افزودن مسیر، ماژول، جدول یا تغییر جریان اصلی، این سند و SITE_MAP را همان‌زمان با کد به‌روز کنید؛ عدد تست یا ادعای آمادگی انتشار را بدون اجرای مربوط ثبت نکنید.
