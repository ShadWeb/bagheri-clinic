<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
require __DIR__ . '/../_core/admin_layout.php';
require_admin();

$errors = [];
$old = [];
$today = (new DateTimeImmutable('today', clinic_tz()))->format('Y-m-d');

// This authenticated endpoint uses admin date rules and the shared slot engine.
if (!is_post() && ($_GET['action'] ?? '') === 'slots') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $date = jalali_string_to_gregorian(is_string($_GET['date_fa'] ?? null) ? $_GET['date_fa'] : '');
    $serviceId = (int) ($_GET['service_id'] ?? 0);
    $stmt = db()->prepare('SELECT duration_min FROM services WHERE id = ? AND is_active = 1');
    $stmt->execute([$serviceId]);
    $duration = $stmt->fetchColumn();
    if (!$date || $duration === false) {
        http_response_code(422);
        echo json_encode(['ok'=>false, 'error'=>'ابتدا خدمت و تاریخ معتبر را انتخاب کنید.'], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(['ok'=>true, 'slots'=>slots_for_date($date, true, (int) $duration)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* ------------------------------------------------------------------ actions */
if (is_post()) {
    admin_require_post();
    $action = (string) ($_POST['action'] ?? '');
    $return = admin_safe_return('appointments.php');
    if ($action === 'schedule') {
        $ok = schedule_day_request((int) ($_POST['id'] ?? 0), en_digits(trim((string) ($_POST['time'] ?? ''))));
        flash_set($ok ? 'success' : 'error', $ok ? 'ساعت هماهنگ‌شده ثبت و نوبت تأیید شد.' : 'ساعت باید آزاد و درخواست در انتظار تماس باشد.');
        redirect($return);
    }

    if ($action === 'status') {
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        if ($id <= 0 || !in_array($status, ['pending', 'confirmed', 'done', 'cancelled'], true)) {
            flash_set('error', 'درخواست نامعتبر است.');
            redirect($return);
        }
        $appointment = find_appointment($id);
        if (!$appointment) {
            flash_set('error', 'نوبت پیدا نشد.');
            redirect($return);
        }
        if ($appointment['status'] !== $status) {
            try {
                if (change_appointment_status($id, $status)) {
                    flash_set('success', 'وضعیت نوبت به «' . appointment_status_fa($status) . '» تغییر کرد.');
                } else {
                    flash_set('error', 'این ساعت یا بخشی از مدت خدمت قبلاً رزرو شده است؛ ساعت دیگری انتخاب کنید.');
                }
            } catch (PDOException $e) {
                $duplicate = $e->getCode() === '23000' || stripos($e->getMessage(), 'UNIQUE') !== false || stripos($e->getMessage(), 'Duplicate') !== false;
                if ($duplicate) {
                    flash_set('error', 'این ساعت در همین تاریخ نوبت فعال دیگری دارد؛ ابتدا آن نوبت را لغو کنید.');
                } else {
                    app_log('error', 'appointment status update failed', ['id' => $id, 'error' => $e->getMessage()]);
                    flash_set('error', 'تغییر وضعیت انجام نشد.');
                }
            }
        }
        redirect($return);
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $appointment = $id > 0 ? find_appointment($id) : null;
        if (!$appointment) {
            flash_set('error', 'نوبت پیدا نشد.');
        } elseif ($appointment['status'] !== 'cancelled') {
            flash_set('error', 'برای حفظ سابقه، ابتدا نوبت را لغو کنید و سپس حذف کنید.');
        } else {
            try {
                $stmt = db()->prepare("DELETE FROM appointments WHERE id = ? AND status = 'cancelled'");
                $stmt->execute([$id]);
                flash_set('success', 'نوبت لغوشده حذف شد.');
                app_log('info', 'appointment deleted by admin', ['id' => $id]);
            } catch (Throwable $e) {
                app_log('error', 'appointment delete failed', ['id' => $id, 'error' => $e->getMessage()]);
                flash_set('error', 'حذف انجام نشد.');
            }
        }
        redirect($return);
    }

    if ($action === 'create') {
        $old = $_POST;
        $result = create_appointment([
            'name'       => (string) ($_POST['name'] ?? ''),
            'phone'      => (string) ($_POST['phone'] ?? ''),
            'service_id' => (int) ($_POST['service_id'] ?? 0),
            'date'       => jalali_string_to_gregorian((string) ($_POST['date_fa'] ?? ''))
                ?? en_digits(trim((string) ($_POST['date'] ?? ''))),
            'time'       => (string) ($_POST['time'] ?? ''),
            'note'       => (string) ($_POST['note'] ?? ''),
        ], 'admin', (string) ($_POST['status'] ?? 'confirmed'), true);

        if ($result['ok']) {
            $created = $result['appointment'] ?? [];
            flash_set('success', 'نوبت دستی برای «' . ($created['name'] ?? ($_POST['name'] ?? '')) . '» ثبت شد.');
            redirect('appointments.php');
        }
        $errors = $result['errors'] ?? ['general' => 'ثبت نوبت انجام نشد.'];
        $errorText = implode(' ', array_values($errors));
        if (in_array($result['code'] ?? 0, [409, 422], true)) {
            // Keep the form open with inline errors instead of redirecting.
        } else {
            flash_set('error', $errorText !== '' ? $errorText : 'خطای سرور.');
            redirect('appointments.php#new');
        }
    }
}

/* ------------------------------------------------------------------ filters */
$statusFilter = (string) ($_GET['status'] ?? '');
$fromFa = normalize_text((string) ($_GET['from_fa'] ?? ''), 30);
$toFa = normalize_text((string) ($_GET['to_fa'] ?? ''), 30);
$from = jalali_string_to_gregorian($fromFa) ?? en_digits(trim((string) ($_GET['from'] ?? '')));
$to = jalali_string_to_gregorian($toFa) ?? en_digits(trim((string) ($_GET['to'] ?? '')));
$q = normalize_text((string) ($_GET['q'] ?? ''), 60);
$serviceFilter = (int) ($_GET['service'] ?? 0);
$workFilter = in_array($_GET['work'] ?? '', ['calls', 'review'], true) ? $_GET['work'] : '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;

$allowedStatuses = ['pending', 'confirmed', 'done', 'cancelled'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
if (!valid_gregorian_date($from)) {
    $from = '';
}
if (!valid_gregorian_date($to)) {
    $to = '';
}
if ($from !== '' && $fromFa === '') {
    $fromFa = jalali_input_value($from);
}
if ($to !== '' && $toFa === '') {
    $toFa = jalali_input_value($to);
}
$quick = (string) ($_GET['quick'] ?? '');
if (in_array($quick, ['today', 'tomorrow', 'week'], true)) {
    $start = new DateTimeImmutable('today', clinic_tz());
    if ($quick === 'tomorrow') $start = $start->modify('+1 day');
    $end = $start;
    if ($quick === 'week') {
        $start = $start->modify('-' . (((int) $start->format('w') + 1) % 7) . ' days');
        $end = $start->modify('+6 days');
    }
    $from = $start->format('Y-m-d'); $to = $end->format('Y-m-d');
    $fromFa = jalali_input_value($from); $toFa = jalali_input_value($to);
}

$where = [];
$params = [];
if ($workFilter !== '') {
    $where[] = "a.status = 'pending'";
    $where[] = $workFilter === 'calls' ? "a.slot_time >= '24:00'" : "a.slot_time < '24:00'";
}
if ($statusFilter !== '') {
    $where[] = 'a.status = ?';
    $params[] = $statusFilter;
}
if ($from !== '') {
    $where[] = 'a.slot_date >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $where[] = 'a.slot_date <= ?';
    $params[] = $to;
}
if ($serviceFilter > 0) {
    $where[] = 'a.service_id = ?';
    $params[] = $serviceFilter;
}
if ($q !== '') {
    $where[] = '(a.name LIKE ? OR a.phone LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . str_replace(' ', '', en_digits($q)) . '%';
}
$whereSql = $where ? implode(' AND ', $where) : '1=1';

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="clinic-appointments.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['پیگیری', 'تاریخ شمسی', 'روز', 'ساعت', 'نام', 'موبایل', 'خدمت', 'وضعیت', 'منبع', 'زمان ثبت', 'یادداشت'], ',', '"', '');
    $csvStmt = db()->prepare("SELECT a.*, s.title AS service_title FROM appointments a LEFT JOIN services s ON s.id=a.service_id WHERE $whereSql ORDER BY a.slot_date DESC, a.slot_time DESC");
    $csvStmt->execute($params);
    while ($row = $csvStmt->fetch()) {
        $cells = [fa_digits($row['id']), fa_date($row['slot_date']), fa_weekday((int) (new DateTimeImmutable($row['slot_date'], clinic_tz()))->format('w')), appointment_public_summary($row)['time_fa'], $row['name'], fa_digits($row['phone']), $row['service_title'] ?? '', appointment_status_fa($row['status']), $row['source'] === 'chat' ? 'دستیار' : ($row['source'] === 'admin' ? 'دستی' : 'آنلاین'), fa_datetime($row['created_at']), $row['note'] ?? ''];
        // Spreadsheet formulas are untrusted input too.
        $cells = array_map(static fn($v) => preg_match('/^[\s]*[=+@-]/u', (string) $v) ? "'" . $v : $v, $cells);
        fputcsv($out, $cells, ',', '"', '');
    }
    fclose($out);
    exit;
}

$totalRows = 0;
$rows = [];
$services = [];
try {
    $pdo = db();
    $services = $pdo->query('SELECT id, title, is_active FROM services ORDER BY sort ASC, id ASC')->fetchAll();
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM appointments a WHERE $whereSql");
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();

    $page = min($page, max(1, (int) ceil($totalRows / $perPage)));
    $offset = ($page - 1) * $perPage;
    $sortSql = $workFilter !== '' ? 'a.slot_date ASC, a.slot_time ASC, a.id ASC' : 'a.slot_date DESC, a.slot_time DESC, a.id DESC';
    $sql = "SELECT a.*, s.title AS service_title, COALESCE(s.duration_min, 30) AS duration_min
            FROM appointments a LEFT JOIN services s ON s.id = a.service_id
            WHERE $whereSql
            ORDER BY $sortSql
            LIMIT $perPage OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    app_log('error', 'appointments list failed', ['error' => $e->getMessage()]);
}
$pages = max(1, (int) ceil($totalRows / $perPage));

$queryBase = array_filter([
    'status'  => $statusFilter,
    'from_fa' => $fromFa,
    'to_fa'   => $toFa,
    'q'       => $q,
    'service' => $serviceFilter ?: '',
    'work'    => $workFilter,
], static fn($v) => $v !== '' && $v !== 0);
$returnQuery = 'appointments.php' . ($queryBase ? '?' . http_build_query($queryBase) : '');
if ($page > 1) $returnQuery .= ($queryBase ? '&' : '?') . 'page=' . $page;
$pageUrl = static function (int $target) use ($queryBase): string {
    $queryBase['page'] = $target;
    return 'appointments.php?' . http_build_query($queryBase);
};

admin_head('نوبت‌ها', 'appointments.php');
admin_flash();

if ($errors): ?>
<div class="flash error" role="alert">
  <?php foreach ($errors as $message): ?><div><?= e($message) ?></div><?php endforeach; ?>
</div>
<?php endif; ?>

<div class="page-head">
  <div>
    <h1>نوبت‌ها</h1>
    <p><?= e(fa_digits($totalRows)) ?> نوبت با فیلتر فعلی · <?= $workFilter === 'calls' ? 'با بیمار تماس بگیرید و ساعت آزاد را ثبت کنید.' : ($workFilter === 'review' ? 'درخواست‌ها را بررسی و تأیید کنید.' : 'ثبت، پیگیری و مدیریت مراجعهٔ بیماران') ?></p>
  </div>
  <div class="actions"><a class="abtn" href="<?= e($returnQuery . (str_contains($returnQuery, '?') ? '&' : '?') . 'export=csv') ?>">دریافت CSV</a><a class="abtn primary" href="#new">ثبت نوبت دستی</a></div>
</div>

<div class="card">
  <form class="filter-form" method="get" action="appointments.php">
    <?php if ($workFilter !== ''): ?><input type="hidden" name="work" value="<?= e($workFilter) ?>"><?php endif; ?>
    <label class="field"><span>وضعیت</span>
      <select name="status">
        <option value="">همه</option>
        <?php foreach ($allowedStatuses as $option): ?>
          <option value="<?= e($option) ?>" <?= $statusFilter === $option ? 'selected' : '' ?>><?= e(appointment_status_fa($option)) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
      <label class="field"><span>از تاریخ (شمسی)</span><input type="text" name="from_fa" value="<?= e($fromFa) ?>" data-jalali-picker autocomplete="off" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۰۱"></label>
      <label class="field"><span>تا تاریخ (شمسی)</span><input type="text" name="to_fa" value="<?= e($toFa) ?>" data-jalali-picker autocomplete="off" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۰۱"></label>
    <label class="field"><span>خدمت</span>
      <select name="service">
        <option value="">همه</option>
        <?php foreach ($services as $service): ?>
          <option value="<?= (int) $service['id'] ?>" <?= $serviceFilter === (int) $service['id'] ? 'selected' : '' ?>><?= e($service['title']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="field"><span>جستجو (نام یا موبایل)</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="مثلاً ۰۹۱۲…"></label>
      <button class="abtn primary" type="submit">اعمال فیلتر</button>
      <a class="abtn ghost" href="appointments.php">پاک کردن</a>
    </form>
    <div class="quick-filters" aria-label="فیلترهای سریع">
      <span>فیلتر سریع:</span>
      <a class="abtn sm" href="appointments.php?quick=today">امروز</a>
      <a class="abtn sm" href="appointments.php?quick=tomorrow">فردا</a>
      <a class="abtn sm" href="appointments.php?quick=week">این هفته</a>
      <a class="abtn sm <?= $workFilter === 'calls' ? 'primary' : '' ?>" href="appointments.php?work=calls">نیازمند تماس و تعیین ساعت</a>
      <a class="abtn sm <?= $workFilter === 'review' ? 'primary' : '' ?>" href="appointments.php?work=review">نیازمند تأیید</a>
    </div>
</div>

<div class="card">
  <?php if (!$rows): ?>
    <div class="empty">نوبتی با این فیلتر پیدا نشد.<br><a class="abtn" href="appointments.php">نمایش همه نوبت‌ها</a> <a class="abtn primary" href="#new">ثبت نوبت دستی</a></div>
  <?php else: ?>
    <div class="table-wrap">
      <table data-mobile-cards>
        <thead>
            <tr><th>#</th><th>تاریخ</th><th>ساعت</th><th>نام</th><th>موبایل</th><th>خدمت</th><th>وضعیت</th><th>منبع</th><th>ثبت</th><th>اقدام</th></tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td><?= e(fa_digits($row['id'])) ?></td>
            <td><?= e(fa_date((string) $row['slot_date'], true)) ?></td>
            <td><?= e(appointment_public_summary($row)['time_fa']) ?></td>
            <td>
              <?= e($row['name']) ?>
              <?php if (!empty($row['note'])): ?><details class="patient-note"><summary>یادداشت بیمار</summary><p><?= e($row['note']) ?></p></details><?php endif; ?>
            </td>
            <td dir="ltr"><a href="tel:<?= e($row['phone']) ?>"><?= e(fa_digits($row['phone'])) ?></a></td>
            <td><?= e($row['service_title'] ?? '—') ?></td>
            <td><?= admin_status_badge((string) $row['status']) ?></td>
            <td><?= $row['source'] === 'admin' ? 'دستی' : ($row['source'] === 'chat' ? 'دستیار' : 'آنلاین') ?></td>
            <td><?= e(fa_datetime((string) ($row['created_at'] ?? ''))) ?></td>
            <td>
              <div class="actions">
                <?php if (substr($row['slot_time'], 0, 5) === '24:00' && $row['status'] === 'pending'): ?>
                <?php $freeTimes = slots_for_date($row['slot_date'], true, (int) $row['duration_min']); ?>
                <form method="post" class="field schedule-form"><?= csrf_field() ?><input type="hidden" name="action" value="schedule"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="return" value="<?= e($returnQuery) ?>"><label><span>پس از تماس، ساعت آزاد را انتخاب کنید</span><select name="time" required><option value="">انتخاب ساعت</option><?php foreach ($freeTimes as $freeTime): ?><option value="<?= e($freeTime) ?>"><?= e(fa_digits($freeTime)) ?></option><?php endforeach; ?></select></label><?php if (!$freeTimes): ?><p class="hint">ساعت آزادی وجود ندارد؛ ساعت کاری و تعطیلی این روز را در تنظیمات بررسی کنید.</p><?php endif; ?><button type="submit" class="abtn sm primary" <?= !$freeTimes ? 'disabled' : '' ?>>ثبت ساعت و تأیید</button></form>
                <?php endif; ?>
                <?php if (substr($row['slot_time'], 0, 5) !== '24:00' && in_array($row['status'], ['pending', 'confirmed'], true)): ?>
                  <?php foreach (($row['status'] === 'pending' ? ['confirmed' => 'تأیید'] : ['done' => 'انجام شد']) as $newStatus => $label): ?>
                  <form method="post" action="appointments.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="status">
                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                    <input type="hidden" name="status" value="<?= e($newStatus) ?>">
                    <input type="hidden" name="return" value="<?= e($returnQuery) ?>">
                    <button class="abtn sm <?= $newStatus === 'confirmed' ? 'primary' : '' ?>" type="submit"><?= e($label) ?></button>
                  </form>
                  <?php endforeach; ?>
                <?php endif; ?>
                <?php if ($row['status'] === 'pending'): ?>
                  <form method="post" action="appointments.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="status" value="cancelled"><input type="hidden" name="return" value="<?= e($returnQuery) ?>">
                    <button class="abtn sm danger" type="submit" data-confirm="این نوبت لغو شود؟">لغو</button>
                  </form>
                <?php elseif ($row['status'] !== 'cancelled'): ?>
                  <form method="post" action="appointments.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="status" value="cancelled"><input type="hidden" name="return" value="<?= e($returnQuery) ?>">
                    <button class="abtn sm danger" type="submit" data-confirm="این نوبت لغو شود؟">لغو</button>
                  </form>
                <?php else: ?>
                  <form method="post" action="appointments.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="return" value="<?= e($returnQuery) ?>">
                    <button class="abtn sm danger" type="submit" data-confirm="این نوبت لغوشده برای همیشه حذف شود؟">حذف</button>
                  </form>
                <?php endif; ?>
                <a class="abtn sm ghost" href="https://wa.me/98<?= e(ltrim($row['phone'], '0')) ?>" target="_blank" rel="noopener">واتساپ</a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pages > 1): ?>
      <nav class="pagination" aria-label="صفحه‌بندی">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
          <?php if ($i === 1 || $i === $pages || abs($i - $page) <= 2): ?>
            <?php if ($i === $page): ?>
              <span class="cur"><?= e(fa_digits($i)) ?></span>
            <?php else: ?>
              <a href="<?= e($pageUrl($i)) ?>"><?= e(fa_digits($i)) ?></a>
            <?php endif; ?>
          <?php elseif (abs($i - $page) === 3): ?>
            <span>…</span>
          <?php endif; ?>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</div>

<div class="card" id="new">
  <h2>ثبت نوبت دستی (تلفنی یا حضوری)</h2>
  <p class="hint">خدمت و تاریخ را انتخاب کنید تا ساعت‌های آزاد نمایش داده شوند؛ سپس مشخصات بیمار را تکمیل و نوبت را ثبت کنید.</p>
  <form method="post" action="appointments.php" data-admin-booking>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="grid3">
      <label class="field"><span>نام و نام خانوادگی</span><input name="name" required maxlength="80" value="<?= e($old['name'] ?? '') ?>"></label>
      <label class="field"><span>موبایل</span><input name="phone" required inputmode="numeric" maxlength="14" dir="ltr" value="<?= e($old['phone'] ?? '') ?>"></label>
      <label class="field"><span>خدمت</span>
        <select name="service_id" required>
          <option value="">انتخاب کنید</option>
          <?php foreach ($services as $service): ?>
            <?php if (empty($service['is_active'])) continue; ?>
            <option value="<?= (int) $service['id'] ?>" <?= (int) ($old['service_id'] ?? 0) === (int) $service['id'] ? 'selected' : '' ?>><?= e($service['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php $oldDateG = jalali_string_to_gregorian((string) ($old['date_fa'] ?? '')) ?? en_digits(trim((string) ($old['date'] ?? ''))); ?>
      <label class="field"><span>تاریخ (شمسی)</span><input type="text" name="date_fa" required value="<?= e($old['date_fa'] ?? jalali_input_value($oldDateG)) ?>" data-jalali-picker autocomplete="off" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۰۱"><span class="hint">مثلاً ۱۴۰۵/۰۱/۱۵</span></label>
      <label class="field"><span>ساعت</span><input type="time" name="time" required value="<?= e($old['time'] ?? '') ?>"></label>
      <label class="field"><span>وضعیت اولیه</span>
        <select name="status">
          <option value="confirmed" <?= ($old['status'] ?? 'confirmed') === 'confirmed' ? 'selected' : '' ?>>تأییدشده</option>
          <option value="pending" <?= ($old['status'] ?? '') === 'pending' ? 'selected' : '' ?>>در انتظار</option>
          <option value="done" <?= ($old['status'] ?? '') === 'done' ? 'selected' : '' ?>>انجام‌شده</option>
        </select>
      </label>
    </div>
    <div class="admin-slot-picker" role="group" aria-label="ساعت‌های آزاد"><p data-slot-status role="status">برای دیدن ساعت‌های آزاد، خدمت و تاریخ را انتخاب کنید.</p><div class="actions" data-slot-options></div><button type="button" class="abtn sm" data-refresh-slots>به‌روزرسانی ساعت‌ها</button></div>
    <label class="field"><span>توضیح (اختیاری)</span><textarea name="note" maxlength="500" rows="2"><?= e($old['note'] ?? '') ?></textarea></label>
    <button class="abtn primary" type="submit">ثبت نوبت</button>
  </form>
</div>
<?php admin_foot(); ?>
