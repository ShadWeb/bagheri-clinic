<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';

header('Cache-Control: no-store');

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'Method Not Allowed'], 405);
}
if (!otp_is_enabled()) {
    json_out(['ok' => false, 'error' => 'سرویس تأیید کد فعال نیست.'], 503);
}

$input = request_json();
if (!csrf_ok($input['csrf'] ?? '')) {
    json_out(['ok' => false, 'error' => 'نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.'], 419);
}
if (!is_string($input['website'] ?? '') || trim((string) ($input['website'] ?? '')) !== '') {
    json_out(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 400);
}

$mobile = normalize_phone((string) ($input['mobile'] ?? ''));
if (!is_valid_mobile($mobile)) {
    json_out(['ok' => false, 'error' => 'شماره موبایل معتبر نیست.'], 422);
}

$code = en_digits(trim((string) ($input['code'] ?? '')));
if (!preg_match('/^\d{4,10}$/', $code)) {
    json_out(['ok' => false, 'error' => 'کد تأیید پیامکی را به‌درستی وارد کنید.'], 422);
}

$bucket = 'otp-verify|' . client_ip() . '|' . $mobile;
if (!rate_limit_ok($bucket, 5, 600, false, true)) {
    json_out(['ok' => false, 'error' => 'تعداد تلاش‌های اشتباه زیاد است. ۱۰ دقیقه بعد دوباره تلاش کنید.'], 429);
}

$result = otp_verify_code($mobile, $code);
if (!$result['ok']) {
    if ($result['code'] === 422) {
        rate_limit_ok($bucket, 5, 600, true, true);
    }
    json_out(['ok' => false, 'error' => $result['error']], $result['code']);
}

$appointments = db_ready() ? otp_patient_appointments($mobile) : [];

json_out([
    'ok'           => true,
    'patient'      => $result['patient'],
    'appointments' => $appointments,
    'csrf'         => csrf_token(),
    'message'      => 'شماره موبایل شما با موفقیت تأیید شد.',
]);
