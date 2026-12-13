<?php
declare(strict_types=1);
require __DIR__ . '/_core/bootstrap.php';
$installLockFile = ($CONFIG['storage_path'] ?? (APP_ROOT . '/storage')) . '/installed.lock';
if (!APP_CONFIGURED && is_file(__DIR__ . '/install.php') && !is_file($installLockFile)) {
    redirect('install.php');
}
require_once APP_ROOT . '/lib/ai.php';
require_once __DIR__ . '/_core/site_content.php';
ob_start('site_customize_html');

$name        = (string) setting('name_fa', 'کلینیک دندانپزشکی دکتر رضا باقری');
$doctor      = (string) setting('doctor_name', 'دکتر رضا باقری');
$specialty   = (string) setting('specialty_fa', 'دندانپزشکی تخصصی و زیبایی');
$address     = (string) setting('address_fa', 'تهران — نشانی در انتظار تأیید');
$hours       = (string) setting('hours_text_fa', 'ساعت کاری در انتظار تأیید');
$addressPending = setting_bool('address_pending', true);
$hoursPending   = setting_bool('hours_pending', true);
$phoneDisplay   = (string) setting('phone1_fa', '۰۲۱-XXXXXXXX');
$phoneRaw       = preg_replace('/[^\d+]/', '', en_digits((string) setting('phone1', ''))) ?? '';
$hasPhone       = strlen($phoneRaw) >= 8;
$instagram      = trim((string) setting('instagram', ''));
$whatsapp       = preg_replace('/[^\d]/', '', en_digits((string) setting('whatsapp', ''))) ?? '';
$mapQuery       = (string) setting('map_query', 'مطب دندانپزشکی دکتر رضا باقری تهران');
$lat            = is_numeric(setting('lat', '')) ? (float) setting('lat') : null;
$lng            = is_numeric(setting('lng', '')) ? (float) setting('lng') : null;
$hasCoords      = $lat !== null && $lng !== null;
$councilCode    = (string) setting('council_code', '58843');
$showCouncil    = setting_bool('show_council_code', false) && setting_bool('council_code_verified', false);
$seoTitle       = (string) setting('seo_title', 'کلینیک دندانپزشکی دکتر رضا باقری | رزرو نوبت آنلاین');
$seoDesc        = (string) setting('seo_description', 'کلینیک دندانپزشکی دکتر رضا باقری در تهران؛ ایمپلنت، طرح لبخند، ارتودنسی، جراحی دندان عقل و پروتز. نوبت خود را آنلاین رزرو کنید.');
$canonical      = base_url('/');
$ogImage        = base_url('assets/img/img-05.webp');
$maxDays        = max(1, (int) setting('max_days_ahead', 30));
$yearFa         = fa_digits(today_jalali()[0]);
$otpEnabled     = otp_is_enabled();
$otpRequired    = otp_is_required();
$patientSession = $otpEnabled ? otp_patient() : null;

// Services: DB first, content/clinic.json as fallback.
$services = [];
try {
    $services = db()->query('SELECT id, title, duration_min FROM services WHERE is_active = 1 ORDER BY sort ASC, id ASC')->fetchAll();
} catch (Throwable $e) {
    $services = [];
}
if (!$services) {
    foreach (clinic_services() as $item) {
        $services[] = ['id' => 0, 'title' => $item['title'] ?? '', 'duration_min' => $item['duration_min'] ?? 30];
    }
}
$featured = array_slice($services, 0, 6);
$extra = array_slice($services, 6);
$srvImgs = ['img-06.webp', 'img-07.webp', 'img-08.webp', 'img-09.webp', 'img-10.webp', 'img-11.webp'];
$srvIcons = ['i-tooth', 'i-scan', 'i-heart', 'i-award', 'i-shield', 'i-heart'];

$googleUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($mapQuery);
$neshanUrl = 'https://neshan.org/maps/search/' . rawurlencode($mapQuery);
$baladUrl  = 'https://balad.ir/search?query=' . rawurlencode($mapQuery);
if ($hasCoords) {
    $googleUrl = 'https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lng;
    $neshanUrl = 'https://neshan.org/maps/@' . $lat . ',' . $lng . ',16z';
    $baladUrl  = 'https://balad.ir/location?latitude=' . $lat . '&longitude=' . $lng;
}

$ld = [
    '@context'        => 'https://schema.org',
    '@type'           => 'Dentist',
    'name'            => $name,
    'description'     => $seoDesc,
    'url'             => $canonical,
    'image'           => $ogImage,
    'medicalSpecialty' => 'Dentistry',
    'areaServed'      => ['@type' => 'City', 'name' => 'تهران'],
    'availableService' => array_map(static fn($s) => [
        '@type' => 'MedicalProcedure',
        'name'  => $s['title'],
    ], $services),
];
if ($hasPhone) {
    $ld['telephone'] = $phoneRaw;
}
if (!$addressPending) {
    $ld['address'] = ['@type' => 'PostalAddress', 'addressLocality' => 'تهران', 'addressCountry' => 'IR', 'streetAddress' => $address];
}
if ($hasCoords) {
    $ld['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => $lat, 'longitude' => $lng];
}
if ($instagram !== '') {
    $ld['sameAs'] = [$instagram];
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($seoTitle) ?></title>
<meta name="description" content="<?= e($seoDesc) ?>">
<meta name="theme-color" content="#458F91">
<link rel="canonical" href="<?= e($canonical) ?>">
<link rel="icon" href="favicon.svg" type="image/svg+xml">
<link rel="preload" href="assets/fonts/Vazirmatn-Regular.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="assets/fonts/Vazirmatn-Bold.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/css/style.css?v=<?= e(APP_VERSION) ?>">
<meta property="og:type" content="website">
<meta property="og:locale" content="fa_IR">
<meta property="og:site_name" content="<?= e($name) ?>">
<meta property="og:title" content="<?= e($seoTitle) ?>">
<meta property="og:description" content="<?= e($seoDesc) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:image" content="<?= e($ogImage) ?>">
<meta name="twitter:card" content="summary_large_image">
<noscript><style>.rv{opacity:1;transform:none}</style></noscript>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</head>
<body>
<a class="skip-link" href="#booking">رفتن به فرم رزرو نوبت</a>

<!-- icons -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
<defs>
<symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.100 4.200 2 2 0 0 1 4.100 2h3a2 2 0 0 1 2 1.700c.1 1 .4 1.900.7 2.800a2 2 0 0 1-.5 2.100L8.100 9.900a16 16 0 0 0 6 6l1.300-1.300a2 2 0 0 1 2.100-.4c.9.300 1.800.6 2.800.7a2 2 0 0 1 1.700 2z"/></symbol>
<symbol id="i-cal" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/></symbol>
<symbol id="i-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></symbol>
<symbol id="i-tooth" viewBox="0 0 24 24"><path d="M12 21c-.9 0-1.300-1.200-1.600-3-.3-1.900-.9-3-2.300-3C5.900 15 4 12.500 4 9.400 4 6.600 5.800 4.500 8.200 4.500c1.400 0 2.600.7 3.800.7s2.400-.7 3.800-.7C18.200 4.500 20 6.600 20 9.400c0 3.100-1.900 5.600-4.100 5.600-1.400 0-2 1.100-2.300 3-.3 1.800-.7 3-1.600 3z"/></symbol>
<symbol id="i-arrow" viewBox="0 0 24 24"><path d="M19 12H5M11 6l-6 6 6 6"/></symbol>
<symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 3l8 3v6c0 5-3.500 8-8 9-4.500-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/></symbol>
<symbol id="i-tag" viewBox="0 0 24 24"><path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.500" cy="8.500" r="1.200"/></symbol>
<symbol id="i-team" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.500"/><path d="M2 20a7 7 0 0 1 14 0M16 4.500a3.500 3.500 0 0 1 0 7M18 20a7 7 0 0 0-3-5.700"/></symbol>
<symbol id="i-monitor" viewBox="0 0 24 24"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></symbol>
<symbol id="i-award" viewBox="0 0 24 24"><circle cx="12" cy="9" r="6"/><path d="M8.500 14.500L7 22l5-3 5 3-1.500-7.500"/></symbol>
<symbol id="i-play" viewBox="0 0 24 24"><path d="M7 4l13 8-13 8z" fill="currentColor"/></symbol>
<symbol id="i-pin" viewBox="0 0 24 24"><path d="M12 22s7-6.200 7-12a7 7 0 0 0-14 0c0 5.800 7 12 7 12z"/><circle cx="12" cy="10" r="2.500"/></symbol>
<symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
<symbol id="i-chat" viewBox="0 0 24 24"><path d="M21 12a8 8 0 0 1-11.600 7.100L4 20l1-4.500A8 8 0 1 1 21 12z"/></symbol>
<symbol id="i-scan" viewBox="0 0 24 24"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M4 12h16"/></symbol>
<symbol id="i-plan" viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/></symbol>
<symbol id="i-heart" viewBox="0 0 24 24"><path d="M12 21s-8-5-8-11a4.500 4.500 0 0 1 8-2.800A4.500 4.500 0 0 1 20 10c0 6-8 11-8 11z"/></symbol>
<symbol id="i-insta" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.500" cy="6.500" r=".8"/></symbol>
<symbol id="i-whats" viewBox="0 0 24 24"><path d="M3 21l1.700-5A8.500 8.500 0 1 1 8 19.300z"/></symbol>
<symbol id="i-check" viewBox="0 0 24 24"><path d="M4 12l5 5L20 6"/></symbol>
</defs>
</svg>

<header id="hd">
  <div class="container nav">
    <a href="#home" class="logo">
      <span class="logo-mark"><svg class="i"><use href="#i-tooth"/></svg></span>
      <span><?= e($name) ?><small><?= e($specialty) ?></small></span>
    </a>
    <nav id="nav">
      <ul>
        <li><a href="#home" class="on">صفحه اصلی</a></li>
        <li><a href="#about">درباره ما</a></li>
        <li><a href="#services">خدمات</a></li>
        <li><a href="#gallery">نمونه کارها</a></li>
        <li><a href="#faq">سؤالات متداول</a></li>
        <li><a href="#contact">تماس با ما</a></li>
      </ul>
    </nav>
    <div class="nav-cta">
      <?php if ($hasPhone): ?>
        <a class="tel" href="tel:<?= e($phoneRaw) ?>"><svg class="i"><use href="#i-phone"/></svg><span dir="ltr"><?= e($phoneDisplay) ?></span></a>
      <?php else: ?>
        <span class="tel" title="شماره در انتظار تأیید"><svg class="i"><use href="#i-phone"/></svg><span dir="ltr"><?= e($phoneDisplay) ?></span></span>
      <?php endif; ?>
      <?php if ($otpEnabled): ?>
      <button type="button" class="btn ghost nav-patient" id="patient-btn" aria-haspopup="dialog" aria-controls="patient-modal" style="padding:10px 16px"><?= $patientSession ? 'نوبت‌های من (' . e(fa_digits($patientSession['mobile'])) . ')' : 'ورود بیمار' ?></button>
      <?php endif; ?>
      <a href="#booking" class="btn" style="padding:11px 24px">رزرو نوبت</a>
      <button class="menu-btn" id="mb" aria-label="منو" aria-expanded="false"><svg class="i"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
    </div>
  </div>
</header>

<main>
<!-- HERO -->
<section class="hero" id="home">
  <div class="container hero-grid">
    <div>
      <span class="eyebrow rv">دانش روز، کیفیت، تکنولوژی دیجیتال و تجربه</span>
      <h1 class="rv d1"><?php if (setting('hero_title', '') !== ''): ?><?= e(setting('hero_title')) ?><?php else: ?>لبخندی که <em>می‌ماند</em>،<br>با <?= e($doctor) ?><?php endif; ?></h1>
      <p class="lead rv d2"><?= e(setting('hero_description', '') ?: 'سلامت دهان و دندان بخش جدایی‌ناپذیر سلامت عمومی است. ماموریت ما ارائه بهترین خدمات، مراقبت و درمان به شما و خانواده‌تان است؛ از خدمات ترمیمی و زیبایی تا ایمپلنت و جراحی دندان، با تجهیزات دیجیتال.') ?></p>
      <div class="hero-actions rv d2">
        <a href="#booking" class="btn"><svg class="i"><use href="#i-cal"/></svg>دریافت نوبت</a>
        <a href="#services" class="btn ghost">مشاهده خدمات</a>
      </div>
      <div class="mini-proof rv d3">
        <span class="pill-live"><span class="dot"></span> رزرو آنلاین، شبانه‌روزی</span>
        <div><b>نوبت شما پس از تأیید کلینیک قطعی می‌شود.</b><small>اطلاعات شما فقط برای هماهنگی نوبت استفاده می‌شود.</small></div>
      </div>
    </div>
    <div class="hero-art rv d2">
      <div class="arch"><img src="assets/img/hero-tooth.svg" width="420" height="540" alt="تصویر نمادین دندان و لبخند سالم"></div>
      <div class="glass g1"><span class="ic"><svg class="i"><use href="#i-clock"/></svg></span><div>رزرو آنلاین<small>در تمام ساعات</small></div></div>
      <div class="glass g2"><span class="ic"><svg class="i"><use href="#i-monitor"/></svg></span><div>تجهیزات دیجیتال<small>درمان دقیق‌تر</small></div></div>
    </div>
  </div>
</section>

<!-- BOOKING -->
<section class="booking" id="booking">
  <div class="container">
    <div class="book-box rv">
      <div class="book-intro">
        <h2>رزرو نوبت آنلاین</h2>
        <p><?= booking_day_only() ? 'خدمت و روز دلخواه را انتخاب کنید؛ منشی برای تعیین ساعت و تأیید نوبت با شما تماس می‌گیرد.' : 'خدمت و تاریخ را انتخاب کنید؛ ساعت‌های آزاد را می‌بینید و در چند ثانیه نوبت می‌گیرید.' ?></p>
        <ul class="book-points">
          <li><svg class="i"><use href="#i-check"/></svg> <?= booking_day_only() ? 'ثبت درخواست روز دلخواه' : 'بدون تماس تلفنی' ?></li>
          <li><svg class="i"><use href="#i-check"/></svg> <?= booking_day_only() ? 'تماس منشی برای هماهنگی ساعت' : 'نمایش ساعت‌های آزاد' ?></li>
          <li><svg class="i"><use href="#i-check"/></svg> تأیید نهایی توسط کلینیک</li>
        </ul>
      </div>
      <form class="book-form real-booking" id="bf" novalidate data-booking-mode="<?= booking_day_only() ? 'day' : 'slots' ?>" data-max-days="<?= $maxDays ?>" data-today="<?= date('Y-m-d') ?>" data-otp-enabled="<?= $otpEnabled ? '1' : '0' ?>" data-otp-required="<?= $otpRequired ? '1' : '0' ?>" data-patient-mobile="<?= e($patientSession['mobile'] ?? '') ?>" data-patient-name="<?= e($patientSession['name'] ?? '') ?>">
        <?php if ($otpEnabled): ?>
        <div class="otp-box<?= $patientSession ? ' verified' : '' ?>" id="otp-box">
          <div class="otp-head">
            <b>تأیید شماره موبایل (ورود با کد پیامکی)</b>
            <span class="otp-pill" id="otp-pill"><?= $patientSession ? 'تأییدشده ✓' : ($otpRequired ? 'الزامی برای ثبت نوبت' : 'ورود سریع') ?></span>
          </div>
          <div id="otp-step-auth"<?= $patientSession ? ' hidden' : '' ?>>
            <div class="otp-row">
              <input type="tel" id="otp-phone" inputmode="numeric" autocomplete="tel" maxlength="14" placeholder="شماره موبایل (۰۹...)" aria-label="شماره موبایل برای ارسال کد" aria-describedby="otp-message">
              <button type="button" class="btn" id="otp-send">ارسال کد</button>
            </div>
            <div class="otp-row" id="otp-code-row" hidden>
              <input type="text" id="otp-code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" placeholder="کد تأیید پیامکی" aria-label="کد تأیید پیامکی" aria-describedby="otp-message">
              <button type="button" class="btn" id="otp-verify">تأیید و ورود</button>
            </div>
            <span class="otp-timer" id="otp-timer" hidden></span>
          </div>
          <div class="otp-done" id="otp-step-done"<?= $patientSession ? '' : ' hidden' ?>>
            <span>شماره تأییدشده: <b id="otp-verified-mobile" dir="ltr"><?= $patientSession ? e(fa_digits($patientSession['mobile'])) : '' ?></b></span>
            <div class="otp-done-actions">
              <button type="button" class="btn ghost" id="otp-my-appts">نوبت‌های من</button>
              <button type="button" class="btn ghost" id="otp-logout">تغییر شماره</button>
            </div>
          </div>
          <p class="patient-message" id="otp-message" role="status" aria-live="polite" hidden></p>
        </div>
        <?php endif; ?>
        <div class="bk-grid">
          <label class="field"><svg class="i"><use href="#i-user"/></svg><input name="name" id="bk-name" required placeholder="نام و نام خانوادگی" aria-label="نام و نام خانوادگی" autocomplete="name" maxlength="80" value="<?= e($patientSession['name'] ?? '') ?>"></label>
          <label class="field"><svg class="i"><use href="#i-phone"/></svg><input name="phone" id="bk-phone" required type="tel" inputmode="numeric" placeholder="شماره موبایل (۰۹...)" aria-label="شماره موبایل" autocomplete="tel" maxlength="14" value="<?= e($patientSession['mobile'] ?? '') ?>"<?= ($patientSession && $otpRequired) ? ' readonly class="verified-input"' : '' ?>></label>
          <label class="field"><svg class="i"><use href="#i-tooth"/></svg>
            <select name="service_id" id="bk-service" required aria-label="نوع خدمت">
              <option value="">نوع خدمت</option>
              <?php foreach ($services as $service): ?>
                <option value="<?= (int) $service['id'] ?>"><?= e($service['title']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <div class="field date-field">
            <svg class="i"><use href="#i-cal"/></svg>
            <input id="bk-date" required readonly role="combobox" placeholder="تاریخ نوبت (شمسی)" aria-label="تاریخ نوبت (شمسی)" aria-controls="bk-cal" inputmode="none" autocomplete="off" aria-haspopup="dialog" aria-expanded="false">
            <input type="hidden" name="date" id="bk-date-g">
          </div>
        </div>

        <div class="cal" id="bk-cal" hidden role="group" aria-label="تقویم انتخاب تاریخ"></div>

        <div class="slots-wrap">
          <div class="slots-head"><b><?= booking_day_only() ? 'هماهنگی ساعت با منشی' : 'ساعت نوبت' ?></b><span id="bk-slots-hint">اول تاریخ را انتخاب کنید.</span></div>
          <div class="slots" id="bk-slots" role="group" aria-label="ساعت‌های آزاد"></div>
          <input type="hidden" name="time" id="bk-time">
        </div>

        <label class="note-field"><span class="sr-only">توضیح اختیاری</span><textarea name="note" id="bk-note" maxlength="500" rows="2" placeholder="توضیح اختیاری (مثلاً درد یا سابقه درمان)" aria-label="توضیح اختیاری"></textarea></label>
        <div class="hp" aria-hidden="true"><label>وب‌سایت<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <input type="hidden" name="csrf" id="bk-csrf" value="<?= e(csrf_token()) ?>">
        <button class="btn bk-submit" type="submit" id="bk-submit"><?= booking_day_only() ? 'ثبت درخواست و تماس منشی' : 'ثبت درخواست نوبت' ?></button>
        <p class="form-note">نوبت شما پس از تأیید کلینیک قطعی می‌شود. اطلاعات فقط برای هماهنگی نوبت استفاده می‌شود.</p>
      </form>
      <div class="bk-success" id="bk-success" hidden aria-live="polite">
        <div class="ok-ic"><svg class="i"><use href="#i-check"/></svg></div>
        <h2>درخواست نوبت ثبت شد</h2>
        <p>کلینیک برای تأیید نهایی با شما تماس می‌گیرد.</p>
        <dl id="bk-summary"></dl>
        <div class="confirmation-actions">
          <button class="btn" type="button" id="bk-calendar">افزودن به تقویم</button>
          <?php if ($hasPhone): ?><a class="btn ghost" href="tel:<?= e($phoneRaw) ?>">تماس با کلینیک</a><?php endif; ?>
          <?php if ($whatsapp !== ''): ?><a class="btn ghost" href="https://wa.me/<?= e($whatsapp) ?>" target="_blank" rel="noopener">واتساپ</a><?php endif; ?>
        </div>
        <button class="btn ghost" type="button" id="bk-again">رزرو نوبت دیگر</button>
        <?php if ($otpEnabled): ?><button class="btn ghost" type="button" id="bk-my-appts">مشاهده نوبت‌های من</button><?php endif; ?>
      </div>
    </div>
  </div>
</section>

<!-- TRUST -->
<section class="trust" id="trust">
  <div class="container trust-grid">
    <div class="tb rv"><div class="ic"><svg class="i"><use href="#i-shield"/></svg></div><b>استاندارد بهداشتی</b></div>
    <div class="tb rv d1"><div class="ic"><svg class="i"><use href="#i-tag"/></svg></div><b>شفافیت هزینه</b></div>
    <div class="tb rv d2"><div class="ic"><svg class="i"><use href="#i-team"/></svg></div><b>مشاوره اختصاصی</b></div>
    <div class="tb rv d3"><div class="ic"><svg class="i"><use href="#i-monitor"/></svg></div><b>تجهیزات دیجیتال</b></div>
    <div class="tb rv d3"><div class="ic"><svg class="i"><use href="#i-heart"/></svg></div><b>پیگیری پس از درمان</b></div>
  </div>
</section>

<!-- ABOUT -->
<section class="about" id="about">
  <div class="container about-grid">
    <div class="about-img rv">
      <div class="main"><img src="assets/img/img-05.webp" width="532" height="449" loading="lazy" alt="محیط درمانی کلینیک دندانپزشکی"></div>
      <div class="exp"><strong>آنلاین</strong>رزرو نوبت</div>
    </div>
    <div class="rv d1">
      <span class="eyebrow">معرفی کلینیک</span>
      <h2>جایی که <em>دندانپزشکی</em> به یک تجربه بی‌نقص تبدیل می‌شود</h2>
      <p>با اعتماد شما می‌توانیم درمانی ماندگار و با بالاترین کیفیت، در شأن و سلامت شما ارائه دهیم. هر برنامه درمانی با توجه به شرایط، نیاز و هدف زیبایی شما طراحی می‌شود.</p>
      <ul class="checks">
        <li>تجهیزات و تکنولوژی دیجیتال</li>
        <li>برنامه درمان اختصاصی</li>
        <li>پیگیری پس از درمان</li>
        <li>مشاوره شفاف پیش از درمان</li>
      </ul>
      <a href="#services" class="btn">بیشتر بدانید<svg class="i"><use href="#i-arrow"/></svg></a>
    </div>
  </div>
</section>

<!-- SERVICES -->
<section id="services">
  <div class="container">
    <div class="sec-title rv"><span class="eyebrow">خدمات ما</span><h2>تمام درمان‌های دندان، <em>در یک مجموعه</em></h2><p>از ایمپلنت و پیوند استخوان تا ارتودنسی و طرح لبخند</p></div>
    <div class="srv-grid">
      <?php foreach ($featured as $i => $service): ?>
      <article class="srv rv <?= $i % 3 === 1 ? 'd1' : ($i % 3 === 2 ? 'd2' : '') ?>">
        <?php $serviceImage = (string) setting('service_image_' . (int) $service['id'], ''); if (!site_image_allowed($serviceImage)) $serviceImage = 'assets/img/' . $srvImgs[$i % 6]; ?>
        <div class="ph"><div class="im"><img src="<?= e($serviceImage) ?>" width="336" height="207" loading="lazy" alt="<?= e($service['title']) ?>"></div><span class="tag"><svg class="i"><use href="#<?= e($srvIcons[$i % 6]) ?>"/></svg></span></div>
        <h3><?= e($service['title']) ?></h3>
        <p><?= e(setting('service_description_' . (int) $service['id'], '') ?: [
            'ایمپلنت دندان' => 'جایگزینی دندان از دست رفته با پایه تیتانیومی، با بررسی وضعیت استخوان و لثه.',
            'جراحی دندان عقل' => 'خارج‌کردن دندان عقل نهفته با رعایت اصول جراحی و حداقل ناراحتی.',
            'ارتودنسی' => 'اصلاح ناهنجاری‌های دندانی و فکی برای رسیدن به ردیف دندان منظم و سالم.',
            'پروتز' => 'جایگزینی دندان‌های از دست رفته با پروتز ثابت و متحرک متناسب با نیاز شما.',
            'انواع پیوند استخوان' => 'بازسازی استخوان فک در موارد کمبود استخوان برای ایجاد بستر مناسب کاشت.',
            'طرح لبخند' => 'لمینیت و کامپوزیت برای لبخندی هماهنگ با فرم صورت و خواسته شما.',
         ][$service['title']] ?? 'مشاوره و بررسی شرایط شما پیش از انتخاب طرح درمان.') ?></p>
        <a href="#booking" data-pick-service="<?= (int) $service['id'] ?>">رزرو این خدمت<svg class="i"><use href="#i-arrow"/></svg></a>
      </article>
      <?php endforeach; ?>
    </div>
    <?php if ($extra): ?>
    <div class="srv-more rv">
      <?php foreach ($extra as $service): ?>
        <a class="chip" href="#booking" data-pick-service="<?= (int) $service['id'] ?>"><?= e($service['title']) ?></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- ADVANCED -->
<section class="adv" id="advanced">
  <div class="container">
    <div class="sec-title rv"><span class="eyebrow">جراحی‌های تکمیلی ایمپلنت</span><h2>خدمات <em>دیگر ما</em></h2><p style="color:#bcd6d6">حتی در موارد کمبود استخوان هم راه حل داریم</p></div>
    <div class="adv-grid">
      <div class="adv-card rv"><div class="n">۰۱</div><h3>جابه‌جایی عصب</h3><p>جابه‌جایی کنترل‌شده عصب فک برای ایجاد فضای کاشت پایه ایمپلنت.</p></div>
      <div class="adv-card rv d1"><div class="n">۰۲</div><h3>لیفت سینوس</h3><p>روشی برای افزایش ارتفاع استخوان در نواحی افت سینوس.</p></div>
      <div class="adv-card rv d2"><div class="n">۰۳</div><h3>ریج اسپلیت / اکسپنشن</h3><p>عریض‌سازی استخوان فک در نواحی تحلیل شدید استخوان.</p></div>
      <div class="adv-card rv d3"><div class="n">۰۴</div><h3>GBR (پیوند استخوان)</h3><p>بازسازی ناحیه دچار تحلیل استخوان با استفاده از پودر استخوان.</p></div>
      <div class="adv-card rv d3"><div class="n">۰۵</div><h3>لیفت کف بینی</h3><p>برای بازسازی، تقویت و استحکام پایه ایمپلنت انجام می‌شود.</p></div>
    </div>
  </div>
</section>

<!-- PROCESS -->
<section id="process">
  <div class="container">
    <div class="sec-title rv"><span class="eyebrow">مسیر درمان</span><h2>چطور از <em>مراقبت</em> می‌کنیم؟</h2></div>
    <div class="steps">
      <div class="step rv"><div class="c"><svg class="i"><use href="#i-chat"/></svg><b>۱</b></div><h3>مشاوره و معاینه</h3><p>بررسی شرایط شما و شنیدن خواسته‌هایتان.</p></div>
      <div class="step rv d1"><div class="c"><svg class="i"><use href="#i-scan"/></svg><b>۲</b></div><h3>تصویربرداری دیجیتال</h3><p>بررسی دقیق با تجهیزات دیجیتال روز.</p></div>
      <div class="step rv d2"><div class="c"><svg class="i"><use href="#i-plan"/></svg><b>۳</b></div><h3>طرح درمان</h3><p>برنامه اختصاصی، شفاف و متناسب با شما.</p></div>
      <div class="step rv d3"><div class="c"><svg class="i"><use href="#i-heart"/></svg><b>۴</b></div><h3>درمان و پیگیری</h3><p>اجرای درمان و مراقبت‌های دوره‌ای.</p></div>
    </div>
  </div>
</section>

<!-- GALLERY -->
<section class="gallery" id="gallery">
  <div class="container">
    <div class="sec-title rv"><span class="eyebrow">نمونه کارها</span><h2>نمونه <em>کارهای ما</em></h2><p>تصاویر نمونه — نمونه‌کارهای واقعی پس از تأیید کلینیک جایگزین می‌شود.</p></div>
    <div class="g-grid">
      <div class="g-item rv"><img src="assets/img/img-12.webp" width="369" height="369" loading="lazy" alt="نمونه درمان زیبایی دندان"></div>
      <div class="g-item rv d1"><img src="assets/img/img-13.webp" width="369" height="369" loading="lazy" alt="نمونه درمان دندانپزشکی"></div>
      <div class="g-item rv d2"><img src="assets/img/img-14.webp" width="367" height="369" loading="lazy" alt="نمونه طرح لبخند"></div>
      <div class="g-item rv"><img src="assets/img/img-15.webp" width="369" height="370" loading="lazy" alt="نمونه درمان ایمپلنت"></div>
      <div class="g-item rv d1"><img src="assets/img/img-16.webp" width="369" height="370" loading="lazy" alt="نمونه درمان ترمیمی"></div>
      <div class="g-item rv d2"><img src="assets/img/img-17.webp" width="367" height="370" loading="lazy" alt="نمونه درمان زیبایی"></div>
    </div>
  </div>
</section>

<!-- BRANDS -->
<section class="brands" id="brands">
  <div class="container">
    <h3>برندهای رایج ایمپلنت</h3>
    <p class="brands-note">انتخاب برند بر اساس طرح درمان و نظر پزشک انجام می‌شود.</p>
    <div class="marquee"><div class="track" id="tr">
      <span>Straumann</span><span>Osstem</span><span>Neodent</span><span>Dio</span><span>Bego</span><span>Biotem</span><span>Livis</span><span>Symphony</span><span>Chaorum</span>
    </div></div>
  </div>
</section>

<!-- FAQ -->
<section id="faq">
  <div class="container faq-wrap">
    <div class="faq-side rv">
      <span class="eyebrow">سؤالات متداول</span>
      <h2>هر چه <em>می‌خواهید بدانید</em> را اینجا بخوانید</h2>
      <p>پاسخ سؤال‌های پرتکرار بیماران درباره ایمپلنت و درمان‌ها. اگر سؤال دیگری دارید، با ما تماس بگیرید.</p>
      <div class="call"><span class="ic"><svg class="i"><use href="#i-phone"/></svg></span><div><b style="color:var(--ink)">سوالی دارید؟ تماس بگیرید</b><br>
        <?php if ($hasPhone): ?><a href="tel:<?= e($phoneRaw) ?>" dir="ltr"><?= e($phoneDisplay) ?></a><?php else: ?><span dir="ltr"><?= e($phoneDisplay) ?></span><?php endif; ?>
      </div></div>
    </div>
    <div class="faq-list rv d1">
      <details open><summary>ایمپلنت دندان چیست و چه مزایایی نسبت به دندان مصنوعی یا بریج دارد؟</summary><p>ایمپلنت یک پایه تیتانیومی است که در استخوان فک قرار می‌گیرد و مثل ریشه دندان عمل می‌کند. مهم‌ترین مزیت آن جلوگیری از تحلیل استخوان و ایجاد حسی طبیعی مشابه دندان واقعی است.</p></details>
      <details><summary>در صورت کمبود استخوان، آیا کاشت ایمپلنت امکان‌پذیر است؟</summary><p>بله، با انواع پیوند و روش‌های روز دنیا امکان بازسازی استخوان وجود دارد و می‌توان بستر مناسب برای کاشت ایمپلنت فراهم کرد.</p></details>
      <details><summary>هزینه ایمپلنت چرا متفاوت است؟</summary><p>عوامل اصلی: برند ایمپلنت، تجربه متخصص، نیاز به جراحی‌های تکمیلی (مثل پیوند استخوان)، نوع روکش و تجهیزات مورد استفاده. برای برآورد دقیق، معاینه لازم است.</p></details>
      <details><summary>عمر ایمپلنت چقدر است؟</summary><p>با مراقبت درست و معاینات دوره‌ای، پایه ایمپلنت می‌تواند مادام‌العمر باقی بماند. روکش ممکن است بعد از ۱۰ تا ۱۵ سال نیاز به تعویض داشته باشد.</p></details>
      <details><summary>شرایط پرداخت چگونه است؟</summary><p>شرایط و گزینه‌های پرداخت به نوع درمان بستگی دارد. برای اطلاع از جزئیات، با کلینیک تماس بگیرید.</p></details>
      <details><summary>لمینیت و کامپوزیت چه تفاوتی دارند؟</summary><p>لمینیت (ونیر سرامیکی) مقاوم‌تر و ماندگارتر است، در حالی که کامپوزیت سریع‌تر و کم‌هزینه‌تر اجرا می‌شود. انتخاب به شرایط دندان و هدف زیبایی بستگی دارد.</p></details>
    </div>
  </div>
</section>

<!-- LOCATION -->
<section class="location" id="location">
  <div class="container loc-grid">
    <div class="loc-info rv">
      <span class="eyebrow">موقعیت کلینیک</span>
      <h2>مسیر و <em>نشانی</em></h2>
      <p class="loc-address"><svg class="i"><use href="#i-pin"/></svg><span><?= e($address) ?><?= $addressPending ? ' <small class="pending">در انتظار تأیید</small>' : '' ?></span></p>
      <p class="loc-hours"><svg class="i"><use href="#i-clock"/></svg><span><?= e($hours) ?><?= $hoursPending ? ' <small class="pending">در انتظار تأیید</small>' : '' ?></span></p>
      <div class="loc-actions">
        <?php if ($hasCoords): ?>
          <button class="btn" type="button" id="map-load"><svg class="i"><use href="#i-pin"/></svg>نمایش نقشه</button>
        <?php else: ?>
          <button class="btn" type="button" disabled title="پس از تأیید مختصات فعال می‌شود">نقشه پس از تأیید فعال می‌شود</button>
        <?php endif; ?>
        <a class="btn ghost" href="<?= e($googleUrl) ?>" target="_blank" rel="noopener">گوگل مپ</a>
        <a class="btn ghost" href="<?= e($neshanUrl) ?>" target="_blank" rel="noopener">نشان</a>
        <a class="btn ghost" href="<?= e($baladUrl) ?>" target="_blank" rel="noopener">بلد</a>
      </div>
      <p class="loc-note"><?= $hasCoords ? 'برای بارگذاری نقشه روی دکمه بزنید؛ نقشه فقط پس از کلیک بارگذاری می‌شود.' : 'مختصات دقیق پس از تأیید کلینیک فعال می‌شود. تا آن زمان از لینک‌های جستجو استفاده کنید.' ?></p>
    </div>
    <div class="loc-map rv d1" id="loc-map" data-lat="<?= $hasCoords ? e((string) $lat) : '' ?>" data-lng="<?= $hasCoords ? e((string) $lng) : '' ?>" data-title="<?= e($name) ?>" data-address="<?= e($addressPending ? 'نشانی در انتظار تأیید' : $address) ?>">
      <img src="assets/img/map-placeholder.svg" width="800" height="600" loading="lazy" alt="نقشه نمادین موقعیت کلینیک">
      <span class="map-badge"><?= $hasCoords ? 'در حال آماده‌سازی نقشه…' : 'موقعیت دقیق در انتظار تأیید' ?></span>
    </div>
  </div>
</section>

<!-- CTA -->
<section class="cta" id="cta">
  <div class="container">
    <div class="cta-box rv">
      <div><h2>برای داشتن لبخندی زیبا و سالم،<br>امروز نوبت بگیرید</h2><p>مشاوره اولیه با تیم ما، قدم اول مسیر درمان شماست.</p></div>
      <a href="#booking" class="btn white"><svg class="i"><use href="#i-cal"/></svg>رزرو نوبت</a>
    </div>
  </div>
</section>
</main>

<footer id="contact">
  <div class="container f-grid">
    <div>
      <a href="#home" class="logo"><span class="logo-mark"><svg class="i"><use href="#i-tooth"/></svg></span><span><?= e($name) ?><small><?= e($specialty) ?></small></span></a>
      <p style="font-size:14.5px">سلامت دهان و دندان شما اولویت ماست. با تجهیزات دیجیتال و تیمی متعهد، درمانی ماندگار و با کیفیت ارائه می‌دهیم.</p>
      <?php if ($instagram !== '' || $whatsapp !== ''): ?>
      <div class="soc">
        <?php if ($instagram !== ''): ?><a href="<?= e($instagram) ?>" target="_blank" rel="noopener" aria-label="اینستاگرام"><svg class="i"><use href="#i-insta"/></svg></a><?php endif; ?>
        <?php if ($whatsapp !== ''): ?><a href="https://wa.me/<?= e($whatsapp) ?>" target="_blank" rel="noopener" aria-label="واتساپ"><svg class="i"><use href="#i-whats"/></svg></a><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <div><h2>دسترسی سریع</h2><ul><li><a href="#about">درباره ما</a></li><li><a href="#services">خدمات</a></li><li><a href="#gallery">نمونه کارها</a></li><li><a href="#faq">سؤالات متداول</a></li><li><a href="#location">موقعیت کلینیک</a></li></ul></div>
    <div><h2>خدمات</h2><ul>
      <?php foreach (array_slice($services, 0, 4) as $service): ?>
        <li><a href="#booking" data-pick-service="<?= (int) $service['id'] ?>"><?= e($service['title']) ?></a></li>
      <?php endforeach; ?>
    </ul></div>
    <div><h2>راه‌های ارتباطی</h2><ul>
      <li class="row"><svg class="i"><use href="#i-pin"/></svg><span><?= e($address) ?></span></li>
      <li class="row"><svg class="i"><use href="#i-phone"/></svg><span>
        <?php if ($hasPhone): ?><a href="tel:<?= e($phoneRaw) ?>" dir="ltr"><?= e($phoneDisplay) ?></a><?php else: ?><span dir="ltr"><?= e($phoneDisplay) ?></span><?php endif; ?>
      </span></li>
      <li class="row"><svg class="i"><use href="#i-clock"/></svg><span><?= e($hours) ?></span></li>
    </ul></div>
  </div>
  <div class="container copy">
    تمامی حقوق این سایت متعلق به <?= e($doctor) ?> می‌باشد. © <?= $yearFa ?>
    <?php if ($showCouncil): ?>
      <span class="council-code">کد نظام پزشکی: <?= e(fa_digits($councilCode)) ?></span>
    <?php endif; ?>
  </div>
</footer>

<div class="mobile-bar" id="mobile-bar">
  <?php if ($otpEnabled): ?><button type="button" class="mb-call" id="patient-mobile-btn" aria-haspopup="dialog" aria-controls="patient-modal">حساب بیمار</button><?php endif; ?>
  <?php if ($hasPhone): ?>
    <a class="mb-call" href="tel:<?= e($phoneRaw) ?>"><svg class="i"><use href="#i-phone"/></svg>تماس</a>
  <?php else: ?>
    <a class="mb-call" href="#contact"><svg class="i"><use href="#i-phone"/></svg>تماس</a>
  <?php endif; ?>
  <a class="mb-book" href="#booking"><svg class="i"><use href="#i-cal"/></svg>رزرو نوبت</a>
</div>

<div class="lb" id="lb" role="dialog" aria-modal="true" aria-label="نمایش تصویر" tabindex="-1"><button type="button" class="lb-close" aria-label="بستن تصویر">×</button><img alt="نمایش تصویر"></div>
<div class="toast" id="ts" role="status" aria-live="polite">درخواست شما ثبت شد؛ به‌زودی با شما تماس می‌گیریم.</div>

<?php if ($otpEnabled): ?>
<dialog id="patient-modal" class="patient-dialog" aria-labelledby="patient-modal-title">
  <div class="patient-head">
    <h2 id="patient-modal-title">حساب بیمار و نوبت‌های من</h2>
    <button type="button" class="patient-close" id="patient-close" aria-label="بستن">×</button>
  </div>
  <div class="patient-body">
    <div id="pm-auth"<?= $patientSession ? ' hidden' : '' ?>>
      <p style="font-size:13.5px;margin-bottom:10px">برای مشاهده نوبت‌های خود یا رزرو سریع نوبت مشاوره، شماره موبایل خود را وارد و کد پیامکی را تأیید کنید.</p>
      <div class="otp-row">
        <input type="tel" id="pm-phone" inputmode="numeric" autocomplete="tel" maxlength="14" placeholder="شماره موبایل (۰۹...)" aria-label="شماره موبایل" aria-describedby="pm-message-auth">
        <button type="button" class="btn" id="pm-send">ارسال کد</button>
      </div>
      <div class="otp-row" id="pm-code-row" hidden>
        <input type="text" id="pm-code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" placeholder="کد تأیید پیامکی" aria-label="کد تأیید" aria-describedby="pm-message-auth">
        <button type="button" class="btn" id="pm-verify">ورود</button>
      </div>
      <span class="otp-timer" id="pm-timer" hidden></span>
      <p class="patient-message" id="pm-message-auth" role="status" aria-live="polite" hidden></p>
    </div>
    <div id="pm-panel"<?= $patientSession ? '' : ' hidden' ?>>
      <p style="font-size:13.5px;margin-bottom:8px">واردشده با شماره: <b id="pm-mobile" dir="ltr"><?= $patientSession ? e(fa_digits($patientSession['mobile'])) : '' ?></b></p>
      <button type="button" class="btn ghost" id="pm-refresh">به‌روزرسانی نوبت‌ها</button>
      <div class="appt-list" id="pm-list" aria-live="polite" aria-busy="false"><p style="font-size:13px">در حال بارگذاری نوبت‌ها…</p></div>
      <div class="otp-done-actions" id="pm-pagination" hidden><button type="button" class="btn ghost" id="pm-prev">صفحه قبل</button><span id="pm-page"></span><button type="button" class="btn ghost" id="pm-next">صفحه بعد</button></div>
      <div class="otp-done-actions" style="margin-top:12px">
        <a href="#booking" class="btn" id="pm-go-book">رزرو نوبت جدید</a>
        <button type="button" class="btn ghost" id="pm-logout">خروج از حساب</button>
      </div>
    </div>
    <p class="patient-message" id="pm-message" role="status" aria-live="polite" hidden></p>
  </div>
</dialog>
<?php endif; ?>

<?php if (ai_available()): ?>
<div class="chat-welcome" id="chat-welcome"><button type="button" aria-label="بستن خوشامد دستیار" id="chat-welcome-close">×</button><span>سلام! من هوش مصنوعی دکتر هستم؛ چطور می‌توانم کمکتان کنم؟</span></div>
<button class="chat-launch" id="chat-launch" type="button" aria-haspopup="dialog" aria-label="گفت‌وگو با دستیار کلینیک" data-csrf="<?= e(csrf_token()) ?>" data-store-text="<?= setting_bool('ai_store_chat_text') ? '1' : '0' ?>"><svg class="i" aria-hidden="true"><use href="#i-chat"/></svg><span>دستیار کلینیک</span></button>
<?php endif; ?>

<script src="assets/js/main.js?v=<?= e(APP_VERSION) ?>" defer></script>
<script src="assets/js/jalali.js" defer></script>
<?php if ($otpEnabled): ?><script src="assets/js/patient.js" defer></script><?php endif; ?>
<script src="assets/js/booking.js?v=<?= e(APP_VERSION) ?>" defer></script>
</body>
</html>
