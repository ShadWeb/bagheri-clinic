<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';

header('Cache-Control: no-store');

if (!otp_is_enabled()) {
    json_out(['ok' => false, 'error' => 'ورود بیمار فعال نیست.'], 503);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $patient = otp_patient();
    if (!$patient) {
        json_out(['ok' => true, 'logged_in' => false, 'patient' => null, 'appointments' => []]);
    }
    $appointments = db_ready() ? otp_patient_appointments((string) $patient['mobile']) : [];
    json_out([
        'ok'           => true,
        'logged_in'    => true,
        'patient'      => [
            'mobile'    => (string) $patient['mobile'],
            'mobile_fa' => fa_digits((string) $patient['mobile']),
            'name'      => (string) ($patient['name'] ?? ''),
        ],
        'appointments' => $appointments,
    ]);
}

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'Method Not Allowed'], 405);
}

$input = request_json();
if (!csrf_ok($input['csrf'] ?? '')) {
    json_out(['ok' => false, 'error' => 'نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.'], 419);
}

$action = (string) ($input['action'] ?? '');
if ($action === 'logout') {
    otp_patient_logout();
    json_out(['ok' => true, 'logged_in' => false, 'csrf' => csrf_token()]);
}

$patient = otp_patient();
if (!$patient) {
    json_out(['ok' => false, 'error' => 'ابتدا با کد پیامکی وارد شوید.'], 401);
}

if ($action === 'cancel') {
    if (!db_ready()) {
        json_out(['ok' => false, 'error' => 'سرویس موقتاً در دسترس نیست.'], 503);
    }
    $id = (int) ($input['id'] ?? 0);
    $appointment = $id > 0 ? find_appointment($id) : null;
    if (!$appointment || normalize_phone((string) $appointment['phone']) !== $patient['mobile']) {
        json_out(['ok' => false, 'error' => 'نوبت پیدا نشد.'], 404);
    }
    if ($appointment['status'] !== 'pending') {
        json_out(['ok' => false, 'error' => 'فقط نوبت‌های در انتظار تأیید را می‌توانید آنلاین لغو کنید؛ برای نوبت‌های تأییدشده با کلینیک تماس بگیرید.'], 422);
    }
    change_appointment_status($id, 'cancelled');
    json_out([
        'ok'           => true,
        'appointments' => otp_patient_appointments((string) $patient['mobile']),
        'message'      => 'نوبت شما لغو شد.',
    ]);
}

json_out(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 422);
