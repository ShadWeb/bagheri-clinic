<?php
declare(strict_types=1);

/**
 * Patient SMS OTP authentication via approagency.ir (server-side proxy).
 * Access tokens remain strictly in the server session and are never sent to JS.
 */

function otp_is_enabled(): bool
{
    global $CONFIG;
    // Policy must not change when a transport dependency is unavailable.
    return !empty($CONFIG['otp_enabled']);
}

function otp_is_available(): bool
{
    global $CONFIG;
    $base = trim((string) ($CONFIG['otp_api_base'] ?? ''));
    return otp_is_enabled() && preg_match('#^https?://#i', $base)
        && filter_var($base, FILTER_VALIDATE_URL)
        && function_exists('curl_init');
}

function otp_is_required(): bool
{
    global $CONFIG;
    if (!otp_is_enabled()) {
        return false;
    }
    return setting_bool('otp_required', !empty($CONFIG['otp_required'] ?? true));
}

function otp_patient(): ?array
{
    $patient = $_SESSION['patient'] ?? null;
    if (!is_array($patient) || empty($patient['mobile']) || !is_valid_mobile((string) $patient['mobile'])) {
        return null;
    }
    return $patient;
}

function otp_patient_logged_in(): bool
{
    return otp_patient() !== null;
}

function otp_patient_login(string $mobile, array $user, string $accessToken): void
{
    $csrf = csrf_token();
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $fullName = trim((string) ($user['full_name'] ?? ''));
    if ($fullName === '') {
        $fullName = trim(((string) ($user['first_name'] ?? '')) . ' ' . ((string) ($user['last_name'] ?? '')));
    }
    $_SESSION['csrf'] = $csrf;
    $_SESSION['patient'] = [
        'mobile'      => $mobile,
        'name'        => normalize_text($fullName, 80),
        'remote_id'   => isset($user['id']) ? (int) $user['id'] : null,
        'verified_at' => time(),
    ];
    $_SESSION['patient_token'] = $accessToken;
    unset($_SESSION['otp_pending']);
    app_log('info', 'patient otp login', ['mobile_tail' => substr($mobile, -4)]);
}

function otp_patient_logout(): void
{
    unset($_SESSION['patient'], $_SESSION['patient_token'], $_SESSION['otp_pending']);
}

function otp_api_post(string $path, array $payload): array
{
    global $CONFIG;
    $base = rtrim(trim((string) ($CONFIG['otp_api_base'] ?? '')), '/');
    if ($base === '' || !preg_match('#^https?://#i', $base) || !filter_var($base, FILTER_VALIDATE_URL)) {
        return ['ok' => false, 'http' => 0, 'data' => [], 'error' => 'سرویس پیامک پیکربندی نشده است.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http' => 0, 'data' => [], 'error' => 'افزونه cURL روی سرور فعال نیست.'];
    }

    $url = $base . '/' . ltrim($path, '/');
    $timeout = max(3, min(20, (int) ($CONFIG['otp_timeout'] ?? 12)));
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $raw = curl_exec($curl);
    $http = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $errNo = curl_errno($curl);
    curl_close($curl);

    if ($raw === false || $errNo !== 0) {
        app_log('warning', 'otp api request failed', ['path' => $path, 'curl_errno' => $errNo]);
        return ['ok' => false, 'http' => 0, 'data' => [], 'error' => 'ارتباط با سرویس پیامک برقرار نشد. چند لحظه دیگر تلاش کنید.'];
    }

    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        $decoded = [];
    }
    return ['ok' => $http >= 200 && $http < 300, 'http' => $http, 'data' => $decoded, 'error' => ''];
}

function otp_send_code(string $mobile): array
{
    global $CONFIG;
    $package = trim((string) ($CONFIG['otp_package_name'] ?? 'com.delfan.cinema'));
    $res = otp_api_post('/auth/login-otp', [
        'mobile'       => $mobile,
        'package_name' => $package !== '' ? $package : 'com.delfan.cinema',
    ]);
    if (!$res['ok']) {
        $msg = $res['error'] !== '' ? $res['error'] : 'ارسال کد تأیید انجام نشد. کمی بعد دوباره تلاش کنید.';
        return ['ok' => false, 'code' => $res['http'] >= 400 ? 422 : 503, 'error' => $msg];
    }
    $_SESSION['otp_pending'] = [
        'mobile'  => $mobile,
        'sent_at' => time(),
    ];
    return ['ok' => true, 'code' => 200];
}

function otp_verify_code(string $mobile, string $code): array
{
    $res = otp_api_post('/auth/check-otp', [
        'mobile' => $mobile,
        'code'   => $code,
        'token'  => $code,
    ]);
    if (!$res['ok']) {
        $apiMsg = strtolower((string) ($res['data']['message'] ?? ''));
        if ($res['http'] === 400 || $res['http'] === 401 || $res['http'] === 422 || str_contains($apiMsg, 'not valid')) {
            return ['ok' => false, 'code' => 422, 'error' => 'کد واردشده نادرست یا منقضی شده است.'];
        }
        $msg = $res['error'] !== '' ? $res['error'] : 'بررسی کد ناموفق بود. دوباره تلاش کنید.';
        return ['ok' => false, 'code' => 503, 'error' => $msg];
    }

    $token = (string) ($res['data']['token'] ?? $res['data']['access_token'] ?? '');
    if ($token === '') {
        app_log('warning', 'otp check succeeded without token');
        return ['ok' => false, 'code' => 502, 'error' => 'پاسخ سرویس تأیید ناقص بود.'];
    }

    $user = is_array($res['data']['user'] ?? null) ? $res['data']['user'] : [];
    otp_patient_login($mobile, $user, $token);
    $patient = otp_patient();

    return [
        'ok'      => true,
        'code'    => 200,
        'patient' => [
            'mobile'    => $mobile,
            'mobile_fa' => fa_digits($mobile),
            'name'      => $patient['name'] ?? '',
        ],
    ];
}

/** Return recent appointments belonging to a verified patient mobile. */
function otp_patient_appointments(string $mobile): array
{
    try {
        $stmt = db()->prepare(
            'SELECT a.*, s.title AS service_title, COALESCE(s.duration_min, ?) AS duration_min
             FROM appointments a
             LEFT JOIN services s ON s.id = a.service_id
             WHERE a.phone = ?
             ORDER BY a.slot_date DESC, a.slot_time DESC, a.id DESC
             LIMIT 20'
        );
        $stmt->execute([max(10, (int) setting('slot_minutes', 30)), $mobile]);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    return array_map(static fn($row) => appointment_public_summary($row), $rows);
}
