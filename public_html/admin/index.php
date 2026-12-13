<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
require __DIR__ . '/../_core/admin_layout.php';
require_admin();

$today = date('Y-m-d');
$weekEnd = date('Y-m-d', strtotime($today . ' +6 days'));

$stats = ['today' => 0, 'pending' => 0, 'week' => 0, 'total' => 0];
$todayList = [];
$upcoming = [];
$workList = [];
$calls = 0;
$reviews = 0;
$queryFailed = false;
try {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE slot_date = ? AND active_flag = 1 AND status <> 'cancelled'");
    $stmt->execute([$today]);
    $stats['today'] = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE status = 'pending' AND slot_date >= ?");
    $stmt->execute([$today]);
    $stats['pending'] = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE status = 'pending' AND slot_time >= '24:00'");
    $stmt->execute(); $calls = (int) $stmt->fetchColumn();
    $reviews = (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status='pending' AND slot_time < '24:00'")->fetchColumn();
    $stmt = $pdo->prepare("SELECT a.*, s.title AS service_title FROM appointments a LEFT JOIN services s ON s.id=a.service_id WHERE a.status='pending' ORDER BY a.slot_date ASC, a.id ASC LIMIT 5");
    $stmt->execute(); $workList = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE slot_date BETWEEN ? AND ? AND active_flag = 1 AND status <> 'cancelled'");
    $stmt->execute([$today, $weekEnd]);
    $stats['week'] = (int) $stmt->fetchColumn();

    $stats['total'] = (int) $pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT a.*, s.title AS service_title FROM appointments a LEFT JOIN services s ON s.id = a.service_id
         WHERE a.slot_date = ? AND a.status <> 'cancelled'
         ORDER BY a.slot_time ASC"
    );
    $stmt->execute([$today]);
    $todayList = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT a.*, s.title AS service_title FROM appointments a LEFT JOIN services s ON s.id = a.service_id
         WHERE a.slot_date > ? AND a.status <> 'cancelled'
         ORDER BY a.slot_date ASC, a.slot_time ASC LIMIT 10"
    );
    $stmt->execute([$today]);
    $upcoming = $stmt->fetchAll();
} catch (Throwable $e) {
    $queryFailed = true;
    app_log('error', 'dashboard query failed', ['error' => $e->getMessage()]);
}

admin_head('داشبورد', 'index.php');
admin_flash();
?>
<div class="page-head">
  <div>
    <h1>میز کار امروز</h1>
    <p><?= e(fa_date($today, true)) ?> · ابتدا درخواست‌های نیازمند پیگیری را بررسی کنید.</p>
  </div>
  <div class="actions">
    <a class="abtn" href="appointments.php">همه نوبت‌ها</a>
    <a class="abtn primary" href="appointments.php#new">ثبت نوبت دستی</a>
  </div>
</div>

<div class="stat-cards">
  <a class="stat-card" href="appointments.php?quick=today"><span>نوبت امروز</span><b><?= e(fa_digits($stats['today'])) ?></b><small>مشاهده برنامهٔ امروز</small></a>
  <a class="stat-card action-stat" href="appointments.php?work=calls"><span>نیازمند تماس</span><b><?= e(fa_digits($calls)) ?></b><small>در انتظار تعیین ساعت توسط منشی</small></a>
  <a class="stat-card action-stat" href="appointments.php?work=review"><span>در انتظار تأیید</span><b><?= e(fa_digits($reviews)) ?></b><small>بررسی درخواست‌های دارای ساعت</small></a>
  <a class="stat-card" href="appointments.php?from=<?= e($today) ?>&to=<?= e($weekEnd) ?>"><span>۷ روز آینده</span><b><?= e(fa_digits($stats['week'])) ?></b><small>مشاهده نوبت‌های پیش رو</small></a>
</div>
<?php if ($queryFailed): ?><div class="flash error" role="alert">خواندن نوبت‌ها کامل نشد؛ صفحه را تازه کنید. اگر خطا ادامه داشت اتصال پایگاه داده را بررسی کنید.</div><?php endif; ?>
<div class="work-grid">
<section class="card"><div class="section-head"><h2>درخواست‌های نیازمند پیگیری</h2><a href="appointments.php?status=pending">نمایش همه درخواست‌ها</a></div>
<p class="hint">درخواست روز: تماس و تعیین ساعت. درخواست دارای ساعت: بررسی و تأیید.</p>
<?php if (!$workList): ?><div class="empty">درخواست منتظر پیگیری ندارید؛ برنامهٔ امروز را در پایین ببینید.</div><?php endif; ?>
<?php foreach ($workList as $item): $isCall = substr($item['slot_time'], 0, 5) === '24:00'; ?>
<article class="work-item"><div class="work-item-head"><strong><?= e($item['name']) ?></strong><span class="badge pending"><?= $isCall ? 'نیازمند تماس' : 'نیازمند تأیید' ?></span></div><p><?= e(fa_date($item['slot_date'], true)) ?> · <?= e($item['service_title'] ?? '') ?><?= $isCall ? '' : ' · ' . e(fa_digits(substr($item['slot_time'], 0, 5))) ?></p>
<?php if ($item['slot_date'] < $today): ?><p class="hint">تاریخ این درخواست گذشته است؛ وضعیت را پس از پیگیری مشخص کنید.</p><?php endif; ?>
<div class="actions"><a class="abtn sm" href="tel:<?= e($item['phone']) ?>">تماس با بیمار</a><a class="abtn sm primary" href="appointments.php?q=<?= e(rawurlencode($item['phone'])) ?>"><?= $isCall ? 'انتخاب ساعت و تأیید' : 'بررسی و تأیید نوبت' ?></a><button type="button" class="abtn sm" data-operator-appointment="<?= (int) $item['id'] ?>">کمک دستیار</button></div></article>
<?php endforeach; ?></section>
<?php require __DIR__ . '/../_core/operator_widget.php'; ?>
</div>
<nav class="section-nav" aria-label="دسترسی‌های پرکاربرد"><a href="settings.php#booking-settings">ساعت کاری و شیوهٔ رزرو</a><a href="settings.php#dayoff">ثبت تعطیلی</a><a href="content.php">متن‌ها و تصاویر سایت</a><a href="services.php">مدیریت خدمات</a></nav>

<div class="card">
  <h2>نوبت‌های امروز</h2>
  <?php if (!$todayList): ?>
    <div class="empty">امروز نوبتی ثبت نشده است.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table data-mobile-cards>
        <thead><tr><th>ساعت</th><th>نام</th><th>موبایل</th><th>خدمت</th><th>وضعیت</th><th>اقدام</th></tr></thead>
        <tbody>
        <?php foreach ($todayList as $row): ?>
          <tr>
            <td><?= e(appointment_public_summary($row)['time_fa']) ?></td>
            <td><?= e($row['name']) ?></td>
            <td dir="ltr"><?= e(fa_digits($row['phone'])) ?></td>
            <td><?= e($row['service_title'] ?? '—') ?></td>
            <td><?= admin_status_badge((string) $row['status']) ?></td>
            <td>
              <div class="actions">
                <?php if ($row['status'] === 'pending' && substr($row['slot_time'], 0, 5) !== '24:00'): ?>
                <form method="post" action="appointments.php">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="status" value="confirmed"><input type="hidden" name="return" value="index.php">
                  <button class="abtn sm primary" type="submit">تأیید</button>
                </form>
                <?php endif; ?>
                <?php if ($row['status'] === 'confirmed' && substr($row['slot_time'], 0, 5) !== '24:00'): ?>
                <form method="post" action="appointments.php">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="status" value="done"><input type="hidden" name="return" value="index.php">
                  <button class="abtn sm" type="submit">انجام شد</button>
                </form>
                <?php endif; ?>
                <a class="abtn sm" href="tel:<?= e($row['phone']) ?>">تماس</a>
                <?php if (substr($row['slot_time'], 0, 5) === '24:00'): ?><a class="abtn sm primary" href="appointments.php?q=<?= e(rawurlencode($row['phone'])) ?>">تعیین ساعت پس از تماس</a><?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>نوبت‌های پیش رو</h2>
  <?php if (!$upcoming): ?>
    <div class="empty">نوبت آینده‌ای ثبت نشده است.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table data-mobile-cards>
        <thead><tr><th>تاریخ</th><th>ساعت</th><th>نام</th><th>خدمت</th><th>وضعیت</th></tr></thead>
        <tbody>
        <?php foreach ($upcoming as $row): ?>
          <tr>
            <td><?= e(fa_date((string) $row['slot_date'], true)) ?></td>
            <td><?= e(appointment_public_summary($row)['time_fa']) ?></td>
            <td><?= e($row['name']) ?></td>
            <td><?= e($row['service_title'] ?? '—') ?></td>
            <td><?= admin_status_badge((string) $row['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php admin_foot(); ?>
