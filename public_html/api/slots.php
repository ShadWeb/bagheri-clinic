<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';

header('Cache-Control: no-store');
if (!db_ready()) {
    json_out(['ok' => false, 'error' => 'سرویس نوبت‌دهی موقتاً در دسترس نیست.'], 503);
}
if (!rate_limit_ok('slots|' . client_ip(), 120, 60)) {
    json_out(['ok' => false, 'error' => 'تعداد درخواست‌ها زیاد است. کمی بعد دوباره تلاش کنید.'], 429);
}

$date = en_digits(trim((string) ($_GET['date'] ?? '')));
if (!valid_gregorian_date($date)) {
    json_out(['ok' => false, 'error' => 'تاریخ نامعتبر است.'], 422);
}

[$allowed, $reason] = date_is_bookable($date);
if (!$allowed) {
    json_out([
        'ok'      => true,
        'date'    => $date,
        'date_fa' => fa_date($date, true),
        'slots'   => [],
        'reason'  => $reason,
    ]);
}

$slots = slots_for_date($date);
json_out([
    'ok'      => true,
    'date'    => $date,
    'date_fa' => fa_date($date, true),
    'slots'   => $slots,
    'reason'  => $slots === [] ? 'برای این روز ساعت آزادی باقی نمانده است.' : '',
]);
