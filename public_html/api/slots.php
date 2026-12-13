<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { header('Allow: GET'); json_out(['ok'=>false,'error'=>'درخواست نامعتبر است.'],405); }

header('Cache-Control: no-store');
if (!db_ready()) {
    json_out(['ok' => false, 'error' => 'سرویس نوبت‌دهی موقتاً در دسترس نیست.'], 503);
}
if (!rate_limit_ok('slots|' . client_ip(), 120, 60)) {
    json_out(['ok' => false, 'error' => 'تعداد درخواست‌ها زیاد است. کمی بعد دوباره تلاش کنید.'], 429);
}

$date = is_string($_GET['date'] ?? null) ? en_digits(trim($_GET['date'])) : '';
if (!valid_gregorian_date($date)) {
    json_out(['ok' => false, 'error' => 'تاریخ نامعتبر است.'], 422);
}

$duration = null;
if (isset($_GET['service_id']) && is_numeric($_GET['service_id'])) {
    $serviceId = (int) $_GET['service_id'];
    try {
        $serviceStmt = db()->prepare('SELECT duration_min FROM services WHERE id = ? AND is_active = 1');
        $serviceStmt->execute([$serviceId]);
        $duration = ($value = $serviceStmt->fetchColumn()) !== false ? (int) $value : null;
    } catch (Throwable $e) {
        $duration = null;
    }
}

[$allowed, $reason] = date_is_bookable($date);
if (!$allowed) {
    json_out([
        'ok'      => true,
        'date'    => $date,
        'date_fa' => fa_date($date, true),
        'weekday_fa' => fa_weekday((int) (new DateTimeImmutable($date . ' 12:00:00', clinic_tz()))->format('w')),
        'slots'   => [],
        'reason'  => $reason,
    ]);
}

$slots = slots_for_date($date, false, $duration);
if (booking_day_only()) json_out(['ok' => true, 'date' => $date, 'mode' => 'day', 'day_available' => booking_day_available($date), 'slots' => [], 'slots_fa' => [], 'reason' => booking_day_available($date) ? 'این روز قابل درخواست است؛ منشی برای تعیین ساعت تماس می‌گیرد.' : 'این روز برای درخواست باز نیست.']);
json_out([
    'ok'      => true,
    'date'    => $date,
    'date_fa' => fa_date($date, true),
    'weekday_fa' => fa_weekday((int) (new DateTimeImmutable($date . ' 12:00:00', clinic_tz()))->format('w')),
    'slots'   => $slots,
    'slots_fa' => array_map('fa_digits', $slots),
    'reason'  => $slots === [] ? 'برای این روز ساعت آزادی باقی نمانده است.' : '',
]);
