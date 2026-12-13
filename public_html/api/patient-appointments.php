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
        json_out(['ok' => true, 'logged_in' => false, 'patient' => null, 'appointments' => [], 'csrf' => csrf_token(), 'otp_pending' => otp_pending()]);
    }
    $dashboard = otp_patient_dashboard($patient['mobile'], query_int('page', 1));
    json_out([
        'ok'           => true,
        'logged_in'    => true,
        'patient'      => [
            'mobile'    => (string) $patient['mobile'],
            'mobile_fa' => fa_digits((string) $patient['mobile']),
            'name'      => (string) ($patient['name'] ?? ''),
        ],
        'csrf' => csrf_token(),
    ] + $dashboard);
}

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'Method Not Allowed'], 405);
}

$input = request_json();
if (!csrf_ok($input['csrf'] ?? '')) {
    json_out(['ok' => false, 'error' => 'نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.'], 419);
}

$action = is_string($input['action'] ?? null) ? $input['action'] : '';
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
    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) json_out(['ok' => false, 'error' => 'نوبت پیدا نشد.'], 404);
    $result = otp_patient_cancel($id, $patient['mobile']);
    if (!$result['ok']) json_out(['ok' => false, 'error' => $result['error']], $result['code']);
    json_out([
        'ok'           => true,
        'message'      => 'نوبت شما لغو شد.',
    ] + otp_patient_dashboard($patient['mobile'], is_scalar($input['page'] ?? null) ? max(1, (int) $input['page']) : 1));
}

json_out(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 422);
