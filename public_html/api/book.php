<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';

header('Cache-Control: no-store');

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'Method Not Allowed'], 405);
}
if (!db_ready()) {
    json_out(['ok' => false, 'error' => 'سرویس نوبت‌دهی موقتاً در دسترس نیست.'], 503);
}

global $CONFIG;
$limit = $CONFIG['rate_limit'] ?? ['max' => 5, 'window' => 3600];
if (!rate_limit_ok('book|' . client_ip(), (int) ($limit['max'] ?? 5), (int) ($limit['window'] ?? 3600))) {
    json_out(['ok' => false, 'error' => 'تعداد درخواست‌های شما زیاد است. لطفاً کمی بعد دوباره تلاش کنید.'], 429);
}

$input = request_json();

if (!csrf_ok($input['csrf'] ?? '')) {
    json_out(['ok' => false, 'error' => 'نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.'], 419);
}

// Honeypot: real users never see or fill this field.
if (!is_string($input['website'] ?? '') || trim($input['website'] ?? '') !== '') {
    app_log('info', 'booking honeypot triggered');
    json_out(['ok' => true, 'spam' => true, 'appointment' => null]);
}

if (otp_is_required()) {
    $patient = otp_patient();
    $phone = normalize_phone(is_string($input['phone'] ?? null) ? $input['phone'] : '');
    if (!$patient || $phone === '' || $patient['mobile'] !== $phone) {
        json_out([
            'ok'           => false,
            'otp_required' => true,
            'errors'       => ['phone' => 'ابتدا شماره موبایل خود را با کد پیامکی تأیید کنید.'],
            'error'        => 'ابتدا شماره موبایل خود را با کد پیامکی تأیید کنید.',
        ], 401);
    }
}

$result = create_appointment($input, 'online', 'pending', false);
if (!$result['ok']) {
    json_out([
        'ok'     => false,
        'errors' => $result['errors'] ?? [],
        'error'  => $result['errors']['general'] ?? 'ثبت نوبت انجام نشد.',
    ], $result['code'] ?? 422);
}

$appointment = $result['appointment'] ?? [];
json_out([
    'ok'          => true,
    'appointment' => appointment_public_summary($appointment),
    'message'     => 'درخواست نوبت ثبت شد.',
], 201);
