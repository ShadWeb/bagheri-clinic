# Changelog

## 1.3.1 — 2026-12-13

- ورود مدیر و هدایت مستقیم به بازیابی در حالت نگهداری؛ صفحهٔ عمومی 503 با طراحی فارسی و واکنش‌گرا.
- گزارش خصوصی مراحل و شروع/پایان فایل‌ها، محدودیت منابع PHP و تشخیص shutdown قابل ثبت؛ دانلود گزارش از پنل.
- پیشرفت تعداد فایل، مراحل نصب، زمان سپری‌شده، بازیابی نمایش پس از reload و خطای روشن قطع ارتباط.
- بستهٔ آماده‌سازی برای فعال‌کردن اصلاحات روی آپدیتر ۱.۲/۱.۳ پیش از نصب نسخهٔ جدید.

## 1.3.0 — 2026-12-13

- طراحی میز کار، منوی دسته‌بندی‌شده و کارت نوبت موبایل؛ صف تماس و تأیید و راهنمای اقدام بعدی.
- دستیار اپراتور با صف و ساعت آزاد واقعی، پاسخ مدل و راهنمای داخلی؛ بدون ابزار تغییر مستقیم داده و با بررسی در فرم موجود.
- انتخاب ساعت آزاد برای منشی و ثبت دستی؛ اصلاح اقدام «انجام شد» برای نوبت تأییدشده و حفظ صفحهٔ فهرست پس از اقدام.
- طراحی دستیار بیمار با راهنمای شروع، کارت درخواست، توضیح مرحلهٔ بعد و جزئیات حریم خصوصی.
- ناوبری بخش‌ها، جستجوی متن و نوار ذخیره؛ حفظ متن در خطای آپلود، ذخیرهٔ تراکنشی و تشخیص تداخل ساعت کاری.
- جلوگیری از ارسال درخواست روز بسته یا پیش از پایان بررسی در رابط بیمار؛ قواعد سرور و OTP حفظ شده‌اند.

## 1.2.0 — 2026-12-13

- اصلاح منو، ستون‌ها و کنترل‌های سایت و پنل برای موبایل، تبلت و دسکتاپ؛ نسخه‌گذاری منابع برای پاک‌شدن کش پس از آپدیت.
- پنل محتوای سایت: ویرایش متن، هیرو، آپلود تصاویر و مخفی‌کردن بخش‌ها؛ توضیح و تصویر قابل ویرایش خدمات.
- انتخاب شیوهٔ رزرو: روز و ساعت یا درخواست روز و تماس منشی؛ ثبت ساعت واقعی با کنترل تداخل و پشتیبانی حساب بیمار، دستیار و CSV.
- ورود API Key رمزگذاری‌شده و نشانی OpenAI-compatible/GapGPT در پنل، خوشامد دستیار شناور و حفظ رزرو با تأیید صریح و OTP.

## 2026-12-12 — 1.1.0 deployment completion
- Fixed updater replacement of the executing PHP page on Windows, retaining atomic file replacement on Linux.
- Set final permissions before replacement, preserve existing permissions, flush writes and reject unreadable staging files.
- Restore the Cloudflare proxy and newly created directories during rollback; protect completed job journals and signed staging metadata.
- Allow existing unexpired admin sessions to recover interrupted MySQL restores using the verified private backup.
- Added Linux Apache/MariaDB integration fixtures with a restricted database account, open_basedir and disabled process functions.
- Set production defaults to `https://baghericlinic.com` and added signed ZIP verification with Linux file modes, source parity and private-file exclusions.

## 2026-12-09
- Fixed booking slot generation to reserve the full selected service duration, including break and booked-interval overlap checks.
- Forced application and explicit database timestamp handling to `Asia/Tehran`.
- Added Jalali weekday fields to slot and booking API responses.
- Rejected malformed or non-UTF-8 JSON request bodies with a JSON 400 response.
- Removed duplicate failed-login throttle consumption and made logout POST+CSRF-only.
- Added a hosting fallback to deny direct access to private application directories.
- Moved the single PHP Jalali converter to `lib/jalali.php` and added the shared browser converter `assets/js/jalali.js`.
- Added regression checks for service duration, Jalali weekday API fields, and malformed JSON.
- Replaced admin Gregorian filters/manual booking/day-off inputs with Jalali pickers; added Persian creation timestamps and Saturday-first, Friday-highlighted calendars.
- Verified all 73,414 days of Jalali 1300–1500 in PHP and JS with 4,824 parity samples and known Esfand leap edges.
- Fixed MySQL TIME values containing seconds, a shared-host MySQL empty-day booking race, and cleared settings incorrectly reverting to seed values.
- Added Jalali booking confirmation, calendar (.ics) download, contact actions, service-aware slot refresh and stale-request protection.
- Added admin quick filters and filtered UTF-8 BOM CSV exports with Jalali dates, Persian timestamps and spreadsheet formula escaping.
- Improved mobile layout, button contrast, keyboard navigation and lightbox focus; verified 360–430px layouts and Lighthouse A11y/BP/SEO 100/100/100.
- Fixed overlapping reactivation of cancelled bookings, nested booking-field validation, private-core denial and safe public error handling.
