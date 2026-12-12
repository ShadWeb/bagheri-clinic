<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';

header('Cache-Control: no-store');

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'Method Not Allowed'], 405);
}
if (!otp_is_available()) {
    json_out(['ok' => false, 'error' => 'سرویس ارسال کد تأیید فعال نیست.'], 503);
}

$input = request_json();
if (!csrf_ok($input['csrf'] ?? '')) {
    json_out(['ok' => false, 'error' => 'نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.'], 419);
}
if (!is_string($input['website'] ?? '') || trim((string) ($input['website'] ?? '')) !== '') {
    json_out(['ok' => true, 'cooldown' => 60, 'message' => 'کد تأیید پیامکی ارسال شد.']);
}

$mobile = normalize_phone((string) ($input['mobile'] ?? ''));
if (!is_valid_mobile($mobile)) {
    json_out(['ok' => false, 'error' => 'شماره موبایل باید با ۰۹ شروع شود و ۱۱ رقم باشد.'], 422);
}

$pending = $_SESSION['otp_pending'] ?? null;
if (is_array($pending) && ($pending['mobile'] ?? '') === $mobile) {
    $elapsed = time() - (int) ($pending['sent_at'] ?? 0);
    if ($elapsed >= 0 && $elapsed < 60) {
        $wait = 60 - $elapsed;
        json_out(['ok' => false, 'cooldown' => $wait, 'error' => 'لطفاً ' . fa_digits($wait) . ' ثانیه دیگر برای ارسال مجدد صبر کنید.'], 429);
    }
}

if (!rate_limit_ok('otp-send-ip|' . client_ip(), 10, 3600, true, true)
    || !rate_limit_ok('otp-send-mob|' . $mobile, 5, 3600, true, true)) {
    json_out(['ok' => false, 'error' => 'تعداد درخواست‌های ارسال کد زیاد است. کمی بعد دوباره تلاش کنید.'], 429);
}

$result = otp_send_code($mobile);
if (!$result['ok']) {
    json_out(['ok' => false, 'error' => $result['error']], $result['code']);
}

json_out([
    'ok'        => true,
    'cooldown'  => 60,
    'mobile_fa' => fa_digits($mobile),
    'message'   => 'کد تأیید به شماره ' . fa_digits($mobile) . ' ارسال شد.',
]);
