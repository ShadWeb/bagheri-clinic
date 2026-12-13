<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
require __DIR__ . '/../_core/admin_layout.php';
require_admin();

$errors = [];
$isPostSave = is_post() && (string) ($_POST['action'] ?? '') === 'save';

$daysOrder = [6 => 'شنبه', 0 => 'یکشنبه', 1 => 'دوشنبه', 2 => 'سه‌شنبه', 3 => 'چهارشنبه', 4 => 'پنجشنبه', 5 => 'جمعه'];
$weeklyForm = $isPostSave ? ($_POST['wh'] ?? []) : weekly_hours_array();

$rangeValue = static function (int $day, int $index): array {
    global $weeklyForm;
    $row = $weeklyForm[$day][$index] ?? [];
    if (!is_array($row)) {
        return ['', ''];
    }
    $start = (string) ($row['start'] ?? $row[0] ?? '');
    $end = (string) ($row['end'] ?? $row[1] ?? '');
    return [$start, $end];
};

if (is_post()) {
    admin_require_post();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $new = [];
        $new['booking_mode'] = ($_POST['booking_mode'] ?? '') === 'day' ? 'day' : 'slots';

        $textKeys = ['name_fa', 'doctor_name', 'specialty_fa', 'address_fa', 'phone1_fa', 'phone2_fa', 'hours_text_fa', 'map_query', 'seo_title', 'seo_description'];
        foreach ($textKeys as $key) {
            $new[$key] = normalize_text((string) ($_POST[$key] ?? ''), $key === 'seo_description' ? 300 : 190);
        }
        if (mb_strlen($new['name_fa'], 'UTF-8') < 3) {
            $errors['name_fa'] = 'نام کلینیک را وارد کنید.';
        }
        if (mb_strlen($new['doctor_name'], 'UTF-8') < 3) {
            $errors['doctor_name'] = 'نام پزشک را وارد کنید.';
        }

        foreach (['phone1', 'phone2'] as $phoneKey) {
            $raw = normalize_phone((string) ($_POST[$phoneKey] ?? ''));
            if ($raw !== '' && !preg_match('/^0\d{9,11}$/', $raw)) {
                $errors[$phoneKey] = 'شماره را با کد شهر یا موبایل، مثلاً ۰۲۱۱۲۳۴۵۶۷۸ وارد کنید.';
                $raw = (string) ($_POST[$phoneKey] ?? '');
            }
            $new[$phoneKey] = $raw;
            $faKey = $phoneKey . '_fa';
            if ($new[$faKey] === '' && $raw !== '') {
                $new[$faKey] = fa_digits($raw);
            }
        }
        if ($new['phone1'] === '' && $new['phone1_fa'] === '') {
            $new['phone1_fa'] = '۰۲۱-XXXXXXXX';
        }

        $wa = normalize_phone((string) ($_POST['whatsapp'] ?? ''));
        if ($wa !== '') {
            if (str_starts_with($wa, '0')) {
                $wa = '98' . substr($wa, 1);
            }
            if (!preg_match('/^98\d{10}$/', $wa)) {
                $errors['whatsapp'] = 'شماره واتساپ را با موبایل ۰۹... یا +۹۸... وارد کنید.';
            }
        }
        $new['whatsapp'] = $wa;

        $instagram = trim((string) ($_POST['instagram'] ?? ''));
        if ($instagram !== '') {
            if (preg_match('/^https?:\/\//i', $instagram)) {
                if (!filter_var($instagram, FILTER_VALIDATE_URL)) {
                    $errors['instagram'] = 'آدرس اینستاگرام معتبر نیست.';
                }
            } else {
                $handle = ltrim($instagram, '@');
                if (!preg_match('/^[A-Za-z0-9._]{2,30}$/', $handle)) {
                    $errors['instagram'] = 'شناسه یا آدرس اینستاگرام معتبر نیست.';
                } else {
                    $instagram = 'https://instagram.com/' . $handle;
                }
            }
        }
        $new['instagram'] = $instagram;

        $latRaw = trim(en_digits((string) ($_POST['lat'] ?? '')));
        $lngRaw = trim(en_digits((string) ($_POST['lng'] ?? '')));
        if ($latRaw !== '' || $lngRaw !== '') {
            if (!is_numeric($latRaw) || !is_numeric($lngRaw)) {
                $errors['lat'] = 'عرض و طول جغرافیایی باید عدد باشند.';
            } else {
                $lat = (float) $latRaw;
                $lng = (float) $lngRaw;
                if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                    $errors['lat'] = 'مختصات خارج از محدوده معتبر است.';
                } elseif (abs($lat) < 0.0001 && abs($lng) < 0.0001) {
                    $errors['lat'] = 'مختصات نمی‌تواند صفر باشد.';
                }
            }
        }
        $new['lat'] = is_numeric($latRaw) ? (string) (float) $latRaw : '';
        $new['lng'] = is_numeric($lngRaw) ? (string) (float) $lngRaw : '';

        $new['council_code'] = preg_replace('/\D/', '', en_digits((string) ($_POST['council_code'] ?? ''))) ?? '';

        $slot = (int) ($_POST['slot_minutes'] ?? 30);
        if ($slot < 10 || $slot > 120) {
            $errors['slot_minutes'] = 'طول هر نوبت باید بین ۱۰ تا ۱۲۰ دقیقه باشد.';
        }
        $new['slot_minutes'] = (string) $slot;

        $maxDays = (int) ($_POST['max_days_ahead'] ?? 30);
        if ($maxDays < 1 || $maxDays > 180) {
            $errors['max_days_ahead'] = 'بازه رزرو باید بین ۱ تا ۱۸۰ روز باشد.';
        }
        $new['max_days_ahead'] = (string) $maxDays;

        $breakStart = en_digits(trim((string) ($_POST['break_start'] ?? '')));
        $breakEnd = en_digits(trim((string) ($_POST['break_end'] ?? '')));
        if (($breakStart === '') !== ($breakEnd === '')) {
            $errors['break_start'] = 'شروع و پایان استراحت را با هم وارد کنید یا هر دو را خالی بگذارید.';
        } elseif ($breakStart !== '') {
            $bs = time_to_min($breakStart);
            $be = time_to_min($breakEnd);
            if ($bs === null || $be === null) {
                $errors['break_start'] = 'ساعت استراحت معتبر نیست.';
            } elseif ($be <= $bs) {
                $errors['break_start'] = 'پایان استراحت باید بعد از شروع آن باشد.';
            }
        }
        $new['break_start'] = $breakStart;
        $new['break_end'] = $breakEnd;

        // Weekly hours: each day may hold up to two ranges.
        $weeklyOut = [];
        foreach ($daysOrder as $day => $label) {
            $ranges = [];
            for ($index = 0; $index < 2; $index++) {
                [$start, $end] = $rangeValue($day, $index);
                $start = en_digits(trim($start));
                $end = en_digits(trim($end));
                if ($start === '' && $end === '') {
                    continue;
                }
                $sm = time_to_min($start);
                $em = time_to_min($end);
                if ($sm === null || $em === null) {
                    $errors['weekly'] = 'ساعت‌های کاری «' . $label . '» معتبر نیست. قالب HH:MM را رعایت کنید.';
                    continue;
                }
                if ($em <= $sm) {
                    $errors['weekly'] = 'در «' . $label . '» پایان هر بازه باید بعد از شروع آن باشد.';
                    continue;
                }
                $ranges[] = [$start, $end];
            }
            $weeklyOut[(string) $day] = $ranges;
            if (count($ranges) === 2 && time_to_min($ranges[1][0]) < time_to_min($ranges[0][1]) && time_to_min($ranges[0][0]) < time_to_min($ranges[1][1])) {
                $errors['weekly'] = 'بازه‌های کاری «' . $label . '» با هم تداخل دارند؛ ساعت شروع و پایان را اصلاح کنید.';
            }
        }
        if ($weeklyOut && !array_filter($weeklyOut)) {
            $errors['weekly'] = 'حداقل یک روز کاری با ساعت مشخص لازم است.';
        }

        if (!$errors) {
            try {
                db()->beginTransaction();
                foreach ($new as $key => $value) {
                    setting_set($key, (string) $value);
                }
                foreach (['address_pending', 'hours_pending', 'council_code_verified', 'show_council_code', 'otp_required'] as $flag) {
                    setting_set($flag, !empty($_POST[$flag]) ? '1' : '0');
                }
                setting_set('weekly_hours', json_encode($weeklyOut, JSON_UNESCAPED_UNICODE));
                db()->commit();
                flash_set('success', 'تنظیمات ذخیره شد.');
                redirect('settings.php');
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                settings_cache(true);
                app_log('error', 'settings save failed', ['error' => $e->getMessage()]);
                $errors['general'] = 'ذخیره تنظیمات انجام نشد.';
            }
        }
    }

    if ($action === 'dayoff_add') {
        $date = jalali_string_to_gregorian((string) ($_POST['date_fa'] ?? ''))
            ?? en_digits(trim((string) ($_POST['date'] ?? '')));
        $reason = normalize_text((string) ($_POST['reason'] ?? ''), 190);
        if (!valid_gregorian_date($date)) {
            flash_set('error', 'تاریخ تعطیلی معتبر نیست.');
        } else {
            try {
                $stmt = db()->prepare('INSERT INTO days_off (date, reason) VALUES (?, ?)');
                $stmt->execute([$date, $reason !== '' ? $reason : null]);
                flash_set('success', 'روز تعطیل اضافه شد: ' . fa_date($date, true));
            } catch (PDOException $e) {
                flash_set('error', 'این تاریخ قبلاً به‌عنوان تعطیلی ثبت شده است.');
            }
        }
        redirect('settings.php#dayoff');
    }

    if ($action === 'dayoff_delete') {
        $date = en_digits(trim((string) ($_POST['date'] ?? '')));
        if (valid_gregorian_date($date)) {
            try {
                $stmt = db()->prepare('DELETE FROM days_off WHERE date = ?');
                $stmt->execute([$date]);
                flash_set('success', 'تعطیلی ' . fa_date($date) . ' حذف شد.');
            } catch (Throwable $e) {
                flash_set('error', 'حذف تعطیلی انجام نشد.');
            }
        }
        redirect('settings.php#dayoff');
    }
}

$isSavePost = is_post() && (string) ($_POST['action'] ?? '') === 'save';
$val = static function (string $key, string $default = '') use ($isSavePost): string {
    if ($isSavePost) {
        return trim((string) ($_POST[$key] ?? ''));
    }
    return (string) setting($key, $default);
};
$boolVal = static function (string $key, bool $default = false) use ($isSavePost): bool {
    return $isSavePost ? !empty($_POST[$key]) : setting_bool($key, $default);
};

$daysOff = [];
try {
    $daysOff = db()->query('SELECT date, reason FROM days_off ORDER BY date ASC')->fetchAll();
} catch (Throwable $e) {
    $daysOff = [];
}

admin_head('تنظیمات', 'settings.php');
admin_flash();
?>
<div class="page-head">
  <div>
    <h1>تنظیمات</h1>
    <p>اطلاعات تماس، ساعت کاری، رزرو و سئو. تغییرات بلافاصله در سایت اعمال می‌شود.</p>
  </div>
</div>

<?php if ($errors): ?>
<div class="flash error" role="alert"><?php foreach ($errors as $message): ?><div><?= e($message) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<?php if ($isSavePost): ?><div class="flash info">تغییرات به‌دلیل خطاهای بالا ذخیره نشد؛ مقادیر واردشده حفظ شده‌اند.</div><?php endif; ?>

<nav class="section-nav" aria-label="بخش‌های تنظیمات"><a href="#clinic-settings">اطلاعات و تماس</a><a href="#booking-settings">رزرو و ساعت کاری</a><a href="#map-settings">موقعیت کلینیک</a><a href="#seo-settings">نمایش در گوگل</a><a href="#dayoff">روزهای تعطیل</a></nav>
<form method="post" action="settings.php" data-track-changes>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">

  <div class="card" id="clinic-settings">
    <h2>اطلاعات کلینیک</h2>
    <div class="grid2">
      <label class="field"><span>نام کلینیک</span><input name="name_fa" required maxlength="190" value="<?= e($val('name_fa', 'کلینیک دندانپزشکی دکتر رضا باقری')) ?>"></label>
      <label class="field"><span>نام پزشک</span><input name="doctor_name" required maxlength="120" value="<?= e($val('doctor_name', 'دکتر رضا باقری')) ?>"></label>
      <label class="field"><span>تخصص / شعار کوتاه</span><input name="specialty_fa" maxlength="190" value="<?= e($val('specialty_fa', 'دندانپزشکی تخصصی و زیبایی')) ?>"></label>
      <label class="field"><span>عبارت ساعت کاری (متن نمایشی)</span><input name="hours_text_fa" maxlength="190" value="<?= e($val('hours_text_fa')) ?>"><span class="hint">این عبارت فقط در سایت نمایش داده می‌شود؛ ساعت‌های قابل رزرو را در «رزرو و ساعت کاری» تنظیم کنید.</span></label>
    </div>
    <label class="field"><span>نشانی</span><input name="address_fa" maxlength="190" value="<?= e($val('address_fa')) ?>"></label>
    <label class="checkline"><input type="checkbox" name="address_pending" value="1" <?= $boolVal('address_pending', true) ? 'checked' : '' ?>> نشانی هنوز تأیید نشده است (برچسب «در انتظار تأیید» نمایش داده شود)</label>
    <label class="checkline"><input type="checkbox" name="hours_pending" value="1" <?= $boolVal('hours_pending', true) ? 'checked' : '' ?>> ساعت کاری هنوز تأیید نشده است</label>

    <div class="grid2" style="margin-top:10px">
      <label class="field"><span>تلفن ۱ (نمایشی)</span><input name="phone1_fa" maxlength="30" value="<?= e($val('phone1_fa', '۰۲۱-XXXXXXXX')) ?>"></label>
      <label class="field"><span>تلفن ۱ (برای لینک تماس)</span><input name="phone1" dir="ltr" maxlength="20" placeholder="02112345678" value="<?= e($val('phone1')) ?>"></label>
      <label class="field"><span>تلفن ۲ (نمایشی)</span><input name="phone2_fa" maxlength="30" value="<?= e($val('phone2_fa')) ?>"></label>
      <label class="field"><span>تلفن ۲ (برای لینک تماس)</span><input name="phone2" dir="ltr" maxlength="20" value="<?= e($val('phone2')) ?>"></label>
      <label class="field"><span>واتساپ (۰۹... یا +۹۸...)</span><input name="whatsapp" dir="ltr" maxlength="20" value="<?= e($val('whatsapp')) ?>"><span class="hint">به‌صورت خودکار با کد کشور ۹۸ ذخیره می‌شود.</span></label>
      <label class="field"><span>اینستاگرام (آدرس یا @شناسه)</span><input name="instagram" dir="ltr" maxlength="120" value="<?= e($val('instagram')) ?>"></label>
    </div>
  </div>

  <div class="card" id="map-settings">
    <h2>موقعیت کلینیک روی نقشه</h2>
    <div class="grid2">
      <label class="field"><span>عرض جغرافیایی (lat)</span><input name="lat" id="adm-lat" dir="ltr" inputmode="decimal" placeholder="35.7218454" value="<?= e($val('lat')) ?>"></label>
      <label class="field"><span>طول جغرافیایی (lng)</span><input name="lng" id="adm-lng" dir="ltr" inputmode="decimal" placeholder="51.3426007" value="<?= e($val('lng')) ?>"></label>
    </div>
    <div class="adm-map-tools">
      <input type="text" id="adm-map-q" placeholder="جستجوی محله یا خیابان روی نقشه (مثلاً: تهران ستارخان)" aria-label="جستجوی موقعیت روی نقشه">
      <button class="abtn" type="button" id="adm-map-search">جستجو روی نقشه</button>
      <button class="abtn danger" type="button" id="adm-map-clear">پاک کردن پین</button>
    </div>
    <div id="adm-map" class="adm-map-box" aria-label="نقشه انتخاب موقعیت کلینیک"></div>
    <p class="hint" id="adm-map-status">برای تعیین موقعیت، روی نقشه کلیک کنید یا پین را بکشید؛ مختصات به‌صورت خودکار پر می‌شوند.</p>
    <label class="field" style="margin-top:12px"><span>عبارت جستجوی نقشه</span><input name="map_query" maxlength="190" value="<?= e($val('map_query')) ?>"><span class="hint">اگر مختصات خالی باشد، دکمه‌های گوگل‌مپ/نشان/بلد از این عبارت استفاده می‌کنند.</span></label>
    <div class="alert info">تا زمانی که مختصات وارد نشود، نقشه در صفحه اصلی نمایش داده نمی‌شود و فقط لینک جستجو فعال است.</div>
  </div>
  <link rel="stylesheet" href="../assets/vendor/leaflet/leaflet.css">
  <script src="../assets/vendor/leaflet/leaflet.js" defer></script>
  <script>
  window.addEventListener('DOMContentLoaded', function () {
    var box = document.getElementById('adm-map');
    var latInput = document.getElementById('adm-lat');
    var lngInput = document.getElementById('adm-lng');
    var searchInput = document.getElementById('adm-map-q');
    var searchBtn = document.getElementById('adm-map-search');
    var clearBtn = document.getElementById('adm-map-clear');
    var statusEl = document.getElementById('adm-map-status');
    if (!box || !latInput || !lngInput || !window.L) return;

    L.Icon.Default.imagePath = '../assets/vendor/leaflet/images/';
    var curLat = parseFloat(latInput.value);
    var curLng = parseFloat(lngInput.value);
    var hasPin = Number.isFinite(curLat) && Number.isFinite(curLng);
    var map = L.map(box).setView(hasPin ? [curLat, curLng] : [35.6892, 51.3890], hasPin ? 16 : 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '© OpenStreetMap'
    }).addTo(map);

    var marker = null;
    function setPin(lat, lng, pan) {
      var fLat = Number(lat).toFixed(6);
      var fLng = Number(lng).toFixed(6);
      latInput.value = fLat;
      lngInput.value = fLng;
      if (!marker) {
        marker = L.marker([lat, lng], { draggable: true }).addTo(map);
        marker.on('dragend', function () {
          var p = marker.getLatLng();
          latInput.value = p.lat.toFixed(6);
          lngInput.value = p.lng.toFixed(6);
        });
      } else {
        marker.setLatLng([lat, lng]);
      }
      if (pan) map.setView([lat, lng], Math.max(map.getZoom(), 15));
    }

    if (hasPin) setPin(curLat, curLng, false);

    map.on('click', function (e) {
      setPin(e.latlng.lat, e.latlng.lng, false);
    });

    function syncFromInputs() {
      var la = parseFloat(latInput.value);
      var ln = parseFloat(lngInput.value);
      if (Number.isFinite(la) && Number.isFinite(ln) && la >= -90 && la <= 90 && ln >= -180 && ln <= 180) {
        setPin(la, ln, true);
      }
    }
    latInput.addEventListener('change', syncFromInputs);
    lngInput.addEventListener('change', syncFromInputs);

    if (clearBtn) {
      clearBtn.addEventListener('click', function () {
        latInput.value = '';
        lngInput.value = '';
        if (marker) { map.removeLayer(marker); marker = null; }
      });
    }

    if (searchBtn && searchInput) {
      var runSearch = function () {
        var q = searchInput.value.trim();
        if (!q) return;
        searchBtn.disabled = true;
        if (statusEl) statusEl.textContent = 'در حال جستجو روی نقشه…';
        fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(q), {
          headers: { Accept: 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (items) {
          if (Array.isArray(items) && items.length > 0) {
            var la = parseFloat(items[0].lat);
            var ln = parseFloat(items[0].lon);
            if (Number.isFinite(la) && Number.isFinite(ln)) {
              setPin(la, ln, true);
              if (statusEl) statusEl.textContent = 'پین روی نتیجه قرار گرفت؛ برای تنظیم دقیق‌تر می‌توانید پین را بکشید.';
              return;
            }
          }
          if (statusEl) statusEl.textContent = 'نتیجه‌ای پیدا نشد؛ می‌توانید مستقیم روی نقشه کلیک کنید.';
        }).catch(function () {
          if (statusEl) statusEl.textContent = 'جستجو انجام نشد؛ می‌توانید مستقیم روی نقشه کلیک کنید.';
        }).finally(function () {
          searchBtn.disabled = false;
        });
      };
      searchBtn.addEventListener('click', runSearch);
      searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); runSearch(); }
      });
    }
  });
  </script>

  <div class="card" id="booking-settings">
    <h2>ساعت کاری هفتگی</h2>
    <label class="field"><span>شیوهٔ رزرو بیماران</span><select name="booking_mode"><option value="slots">انتخاب روز و ساعت آزاد توسط بیمار</option><option value="day" <?= $val('booking_mode') === 'day' ? 'selected' : '' ?>>انتخاب روز؛ تماس منشی و تعیین ساعت</option></select><span class="hint">منشی از فهرست نوبت‌ها ساعت را پس از تماس ثبت و تأیید می‌کند.</span></label>
    <p class="hint">هر روز حداکثر دو بازه. برای تعطیلی روز، هر دو بازه را خالی بگذارید. قالب: HH:MM (مثلاً 12:00).</p>
    <div class="table-wrap">
      <table>
        <thead><tr><th>روز</th><th>بازه ۱ — شروع</th><th>بازه ۱ — پایان</th><th>بازه ۲ — شروع</th><th>بازه ۲ — پایان</th></tr></thead>
        <tbody>
        <?php foreach ($daysOrder as $day => $label): ?>
          <?php [$s1, $e1] = $rangeValue($day, 0); [$s2, $e2] = $rangeValue($day, 1); ?>
          <tr>
            <td><b><?= e($label) ?></b></td>
            <td><input type="time" aria-label="<?= e($label) ?> شروع بازه اول" name="wh[<?= $day ?>][0][start]" value="<?= e($s1) ?>"></td>
            <td><input type="time" aria-label="<?= e($label) ?> پایان بازه اول" name="wh[<?= $day ?>][0][end]" value="<?= e($e1) ?>"></td>
            <td><input type="time" aria-label="<?= e($label) ?> شروع بازه دوم" name="wh[<?= $day ?>][1][start]" value="<?= e($s2) ?>"></td>
            <td><input type="time" aria-label="<?= e($label) ?> پایان بازه دوم" name="wh[<?= $day ?>][1][end]" value="<?= e($e2) ?>"></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="grid3" style="margin-top:16px">
      <label class="field"><span>طول هر نوبت (دقیقه)</span><input type="number" name="slot_minutes" min="10" max="120" step="5" value="<?= e($val('slot_minutes', '30')) ?>"></label>
      <label class="field"><span>شروع استراحت</span><input type="time" name="break_start" value="<?= e($val('break_start')) ?>"></label>
      <label class="field"><span>پایان استراحت</span><input type="time" name="break_end" value="<?= e($val('break_end')) ?>"></label>
      <label class="field"><span>حداکثر روز آینده برای رزرو</span><input type="number" name="max_days_ahead" min="1" max="180" value="<?= e($val('max_days_ahead', '30')) ?>"></label>
    </div>
    <label class="checkline" style="margin-top:8px"><input type="checkbox" name="otp_required" value="1" <?= $boolVal('otp_required', true) ? 'checked' : '' ?>> تأیید پیامکی شماره موبایل بیمار (OTP) پیش از ثبت نوبت الزامی باشد<?= otp_is_enabled() ? '' : ' (سرویس OTP در config.php غیرفعال است)' ?></label>
  </div>

  <div class="card">
    <h2>کد نظام پزشکی</h2>
    <div class="grid2">
      <label class="field"><span>کد نظام پزشکی</span><input name="council_code" dir="ltr" maxlength="12" value="<?= e($val('council_code', '58843')) ?>"></label>
      <div>
        <label class="checkline"><input type="checkbox" name="council_code_verified" value="1" <?= $boolVal('council_code_verified') ? 'checked' : '' ?>> صحت کد و انتساب آن به پزشک تأیید شده است</label>
        <label class="checkline"><input type="checkbox" name="show_council_code" value="1" <?= $boolVal('show_council_code') ? 'checked' : '' ?>> نمایش کد در فوتر سایت</label>
      </div>
    </div>
    <div class="alert">تا زمانی که هر دو گزینه تأیید نشوند، کد در سایت نمایش داده نمی‌شود.</div>
  </div>

  <div class="card" id="seo-settings">
    <h2>سئو</h2>
    <label class="field"><span>عنوان صفحه</span><input name="seo_title" maxlength="190" value="<?= e($val('seo_title')) ?>"></label>
    <label class="field"><span>توضیح متا</span><textarea name="seo_description" maxlength="300" rows="3"><?= e($val('seo_description')) ?></textarea></label>
  </div>

  <div class="save-bar"><p data-save-status>تغییرات پس از ذخیره روی سایت اعمال می‌شوند.</p><button class="abtn primary" type="submit">ذخیره همه تنظیمات</button></div>
</form>

<div class="card" id="dayoff">
  <h2>روزهای تعطیل</h2>
  <p class="hint">در این تاریخ‌ها رزرو آنلاین بسته می‌شود.</p>
  <form method="post" action="settings.php" class="filter-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="dayoff_add">
    <label class="field"><span>تاریخ (شمسی)</span><input type="text" name="date_fa" required data-jalali-picker autocomplete="off" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۰۱"></label>
    <label class="field"><span>علت (اختیاری)</span><input name="reason" maxlength="190" placeholder="تعطیل رسمی"></label>
    <button class="abtn primary" type="submit">افزودن تعطیلی</button>
  </form>
  <?php if (!$daysOff): ?>
    <div class="empty">تعطیلی ثبت نشده است.</div>
  <?php else: ?>
    <div class="dayoff-list">
      <?php foreach ($daysOff as $dayOff): ?>
        <span class="dayoff">
          <?= e(fa_date((string) $dayOff['date'], true)) ?><?= !empty($dayOff['reason']) ? ' — ' . e($dayOff['reason']) : '' ?>
          <form method="post" action="settings.php" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="dayoff_delete">
            <input type="hidden" name="date" value="<?= e($dayOff['date']) ?>">
            <button type="submit" aria-label="حذف تعطیلی" data-confirm="این تعطیلی حذف شود؟">×</button>
          </form>
        </span>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php admin_foot(); ?>
