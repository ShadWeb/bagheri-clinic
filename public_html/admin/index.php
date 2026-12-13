<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
require __DIR__ . '/../_core/admin_layout.php';
require_admin();

$today = date('Y-m-d');
$weekEnd = date('Y-m-d', strtotime($today . ' +7 days'));

$stats = ['today' => 0, 'pending' => 0, 'week' => 0, 'total' => 0];
$todayList = [];
$upcoming = [];
try {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE slot_date = ? AND active_flag = 1 AND status <> 'cancelled'");
    $stmt->execute([$today]);
    $stats['today'] = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE status = 'pending' AND slot_date >= ?");
    $stmt->execute([$today]);
    $stats['pending'] = (int) $stmt->fetchColumn();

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
    app_log('error', 'dashboard query failed', ['error' => $e->getMessage()]);
}

admin_head('داشبورد', 'index.php');
admin_flash();
?>
<div class="page-head">
  <div>
    <h1>داشبورد</h1>
    <p><?= e(fa_date($today, true)) ?></p>
  </div>
  <div class="actions">
    <a class="abtn" href="appointments.php">همه نوبت‌ها</a>
    <a class="abtn primary" href="appointments.php#new">ثبت نوبت دستی</a>
  </div>
</div>

<div class="stat-cards">
  <div class="stat-card"><b><?= e(fa_digits($stats['today'])) ?></b><span>نوبت امروز</span></div>
  <div class="stat-card"><b><?= e(fa_digits($stats['pending'])) ?></b><span>در انتظار تأیید</span><br><a href="appointments.php?status=pending">بررسی</a></div>
  <div class="stat-card"><b><?= e(fa_digits($stats['week'])) ?></b><span>۷ روز آینده</span></div>
  <div class="stat-card"><b><?= e(fa_digits($stats['total'])) ?></b><span>کل نوبت‌ها</span></div>
</div>

<div class="card">
  <h2>نوبت‌های امروز</h2>
  <?php if (!$todayList): ?>
    <div class="empty">امروز نوبتی ثبت نشده است.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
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
                <?php if ($row['status'] !== 'confirmed' && substr($row['slot_time'], 0, 5) !== '24:00'): ?>
                <form method="post" action="appointments.php">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="status" value="confirmed"><input type="hidden" name="return" value="index.php">
                  <button class="abtn sm primary" type="submit">تأیید</button>
                </form>
                <?php endif; ?>
                <?php if ($row['status'] !== 'done' && substr($row['slot_time'], 0, 5) !== '24:00'): ?>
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
      <table>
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
