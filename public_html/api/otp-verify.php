<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';

header('Cache-Control: no-store');

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'Method Not Allowed'], 405);
}
if (!otp_is_available()) {
    json_out(['ok' => false, 'error' => 'سرویس تأیید کد فعال نیست.'], 503);
}

$input = request_json();
if (!csrf_ok($input['csrf'] ?? '')) {
    json_out(['ok' => false, 'error' => 'نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.'], 419);
}
if (!is_string($input['website'] ?? '') || trim((string) ($input['website'] ?? '')) !== '') {
    json_out(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 400);
}

$mobile = normalize_phone(is_string($input['mobile'] ?? null) ? $input['mobile'] : '');
if (!is_valid_mobile($mobile)) {
    json_out(['ok' => false, 'error' => 'شماره موبایل معتبر نیست.'], 422);
}

$code = en_digits(trim(is_string($input['code'] ?? null) ? $input['code'] : ''));
if (!preg_match('/^\d{4,10}$/', $code)) {
    json_out(['ok' => false, 'error' => 'کد تأیید پیامکی را به‌درستی وارد کنید.'], 422);
}

$bucket = 'otp-verify|' . client_ip() . '|' . $mobile;
if (!rate_limit_ok($bucket, 5, 600, true, true)) {
    json_out(['ok' => false, 'error' => 'تعداد تلاش‌های اشتباه زیاد است. ۱۰ دقیقه بعد دوباره تلاش کنید.'], 429);
}

$result = otp_verify_code($mobile, $code);
if (!$result['ok']) {
    json_out(['ok' => false, 'error' => $result['error'], 'otp_expired' => $result['otp_expired'] ?? false], $result['code']);
}

$appointments = null;
try {
    $appointments = otp_patient_appointments($mobile);
} catch (Throwable $e) {
    app_log('warning', 'patient dashboard unavailable after login', ['type' => get_class($e)]);
}

json_out([
    'ok'           => true,
    'patient'      => $result['patient'],
    'appointments' => $appointments,
    'csrf'         => csrf_token(),
    'message'      => 'شماره موبایل شما با موفقیت تأیید شد.',
]);
