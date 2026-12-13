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
    if (!is_array($patient) || !is_string($patient['mobile'] ?? null) || !is_valid_mobile($patient['mobile'])) {
        return null;
    }
    return $patient;
}

function otp_patient_logged_in(): bool
{
    return otp_patient() !== null;
}

function otp_patient_login(string $mobile, array $user, string $accessToken): bool
{
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        if (!session_regenerate_id(true)) return false;
    }
    $previous = otp_patient();
    if ($previous && $previous['mobile'] !== $mobile) {
        unset($_SESSION['chat_history'], $_SESSION['chat_proposal'], $_SESSION['chat_confirmed']);
    }
    $fullName = is_string($user['full_name'] ?? null) ? trim($user['full_name']) : '';
    if ($fullName === '') {
        $fullName = trim((is_string($user['first_name'] ?? null) ? $user['first_name'] : '') . ' '
            . (is_string($user['last_name'] ?? null) ? $user['last_name'] : ''));
    }
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['patient'] = [
        'mobile'      => $mobile,
        'name'        => normalize_text($fullName, 80),
        'remote_id'   => is_scalar($user['id'] ?? null) ? (int) $user['id'] : null,
        'verified_at' => time(),
    ];
    $_SESSION['patient_token'] = $accessToken;
    unset($_SESSION['otp_pending']);
    app_log('info', 'patient otp login', ['mobile_tail' => substr($mobile, -4)]);
    return true;
}

function otp_patient_logout(): void
{
    unset($_SESSION['patient'], $_SESSION['patient_token'], $_SESSION['otp_pending']);
    unset($_SESSION['chat_history'], $_SESSION['chat_proposal'], $_SESSION['chat_confirmed']);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
}

/** Only a recent challenge issued to this session can be verified. */
function otp_pending(): ?array
{
    global $CONFIG;
    $pending = $_SESSION['otp_pending'] ?? null;
    $ttl = max(60, min(600, (int) ($CONFIG['otp_code_ttl'] ?? 600)));
    if (!is_array($pending) || !is_string($pending['mobile'] ?? null)
        || !is_valid_mobile($pending['mobile']) || !is_int($pending['sent_at'] ?? null)
        || $pending['sent_at'] > time() || time() - $pending['sent_at'] >= $ttl) {
        unset($_SESSION['otp_pending']);
        return null;
    }
    return ['mobile' => $pending['mobile'], 'cooldown' => max(0, 60 - (time() - $pending['sent_at']))];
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
    unset($curl);

    if ($raw === false || $errNo !== 0) {
        app_log('warning', 'otp api request failed', ['path' => $path, 'curl_errno' => $errNo]);
        return ['ok' => false, 'http' => 0, 'data' => [], 'error' => 'ارتباط با سرویس پیامک برقرار نشد. چند لحظه دیگر تلاش کنید.'];
    }

    try {
        $decoded = json_decode((string) $raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        $decoded = null;
    }
    if (!is_array($decoded) || array_is_list($decoded)) {
        return ['ok' => false, 'http' => 502, 'data' => [], 'error' => 'پاسخ سرویس پیامک معتبر نبود. دوباره تلاش کنید.'];
    }
    $success = $http >= 200 && $http < 300 && ($decoded['ok'] ?? true) !== false
        && ($decoded['success'] ?? true) !== false && ($decoded['status'] ?? '') !== 'error';
    return ['ok' => $success, 'http' => $http, 'data' => $decoded, 'error' => ''];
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
        $status = $res['http'] === 429 ? 429 : ($res['http'] >= 500 || $res['http'] === 0 ? 503 : 422);
        return ['ok' => false, 'code' => $status, 'cooldown' => $status === 429 ? 60 : 0, 'error' => $msg];
    }
    $_SESSION['otp_pending'] = [
        'mobile'  => $mobile,
        'sent_at' => time(),
    ];
    return ['ok' => true, 'code' => 200];
}

function otp_verify_code(string $mobile, string $code): array
{
    $pending = otp_pending();
    if (!$pending || $pending['mobile'] !== $mobile) {
        return ['ok' => false, 'code' => 409, 'otp_expired' => true, 'error' => 'ابتدا برای همین شماره کد تازه دریافت کنید.'];
    }
    $res = otp_api_post('/auth/check-otp', [
        'mobile' => $mobile,
        'code'   => $code,
        'token'  => $code,
    ]);
    if (!$res['ok']) {
        $apiMsg = is_string($res['data']['message'] ?? null) ? strtolower($res['data']['message']) : '';
        if ($res['http'] === 400 || $res['http'] === 401 || $res['http'] === 422 || str_contains($apiMsg, 'not valid')) {
            return ['ok' => false, 'code' => 422, 'error' => 'کد واردشده نادرست یا منقضی شده است.'];
        }
        $msg = $res['error'] !== '' ? $res['error'] : 'بررسی کد ناموفق بود. دوباره تلاش کنید.';
        return ['ok' => false, 'code' => $res['http'] === 429 ? 429 : 503, 'error' => $msg];
    }

    $token = $res['data']['token'] ?? $res['data']['access_token'] ?? null;
    if (!is_string($token) || trim($token) === '') {
        app_log('warning', 'otp check succeeded without token');
        return ['ok' => false, 'code' => 502, 'error' => 'پاسخ سرویس تأیید ناقص بود.'];
    }

    $user = is_array($res['data']['user'] ?? null) ? $res['data']['user'] : [];
    if (isset($user['mobile']) && (!is_string($user['mobile']) || normalize_phone($user['mobile']) !== $mobile)) {
        return ['ok' => false, 'code' => 502, 'error' => 'شماره تأییدشده با درخواست شما مطابقت ندارد.'];
    }
    if (!otp_patient_login($mobile, $user, $token)) {
        return ['ok' => false, 'code' => 503, 'error' => 'ورود انجام نشد. دوباره تلاش کنید.'];
    }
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
function otp_patient_appointments(string $mobile, int $page = 1): array
{
    return otp_patient_dashboard($mobile, $page)['appointments'];
}

function otp_patient_can_cancel(array $appointment): bool
{
    $date = (string) ($appointment['slot_date'] ?? '');
    $time = substr((string) ($appointment['slot_time'] ?? ''), 0, 5);
    if (($appointment['status'] ?? '') === 'pending' && $time === '24:00') return valid_gregorian_date($date) && $date >= date('Y-m-d');
    return ($appointment['status'] ?? '') === 'pending' && (int) ($appointment['active_flag'] ?? 0) === 1
        && valid_gregorian_date($date) && time_to_min($time) !== null
        && $date . ' ' . $time . ':00' > date('Y-m-d H:i:s');
}

function otp_patient_dashboard(string $mobile, int $page = 1): array
{
    $page = max(1, min(10000, $page));
    $stmt = db()->prepare(
        'SELECT a.*, s.title AS service_title, COALESCE(s.duration_min, ?) AS duration_min
         FROM appointments a
         LEFT JOIN services s ON s.id = a.service_id
         WHERE a.phone = ?
         ORDER BY a.slot_date DESC, a.slot_time DESC, a.id DESC
         LIMIT 21 OFFSET ' . (($page - 1) * 20)
    );
    $stmt->execute([max(10, (int) setting('slot_minutes', 30)), $mobile]);
    $rows = $stmt->fetchAll();
    $more = count($rows) > 20;
    return [
        'appointments' => array_map(static fn(array $row) => appointment_public_summary($row) + ['can_cancel' => otp_patient_can_cancel($row)], array_slice($rows, 0, 20)),
        'page' => $page, 'has_more' => $more,
    ];
}

/** One conditional write prevents cancellation from overwriting admin changes. */
function otp_patient_cancel(int $id, string $mobile): array
{
    $sqlite = db_driver() === 'sqlite';
    try {
        // Share the booking/admin mutex so freeing a slot is serialized too.
        if ($sqlite) db()->exec('BEGIN IMMEDIATE');
        else {
            db()->beginTransaction();
            db()->query("SELECT skey FROM settings WHERE skey = 'weekly_hours' FOR UPDATE")->fetchAll();
        }
        $now = date('Y-m-d H:i:s');
        $stmt = db()->prepare("UPDATE appointments SET status = 'cancelled', active_flag = NULL
            WHERE id = ? AND phone = ? AND status = 'pending' AND (active_flag = 1 OR slot_time IN ('24:00', '24:00:00'))
            AND (slot_date > ? OR (slot_date = ? AND (slot_time > ? OR slot_time IN ('24:00', '24:00:00'))))");
        $stmt->execute([$id, $mobile, substr($now, 0, 10), substr($now, 0, 10), substr($now, 11)]);
        $result = ['ok' => true];
        if ($stmt->rowCount() !== 1) {
            $lookup = db()->prepare('SELECT id FROM appointments WHERE id = ? AND phone = ?');
            $lookup->execute([$id, $mobile]);
            $result = $lookup->fetch()
                ? ['ok' => false, 'code' => 422, 'error' => 'فقط نوبت‌های آینده و در انتظار تأیید را می‌توانید آنلاین لغو کنید؛ برای سایر نوبت‌ها با کلینیک تماس بگیرید.']
                : ['ok' => false, 'code' => 404, 'error' => 'نوبت پیدا نشد.'];
        }
        if ($sqlite) db()->exec('COMMIT'); else db()->commit();
        return $result;
    } catch (Throwable $e) {
        try { if ($sqlite) db()->exec('ROLLBACK'); elseif (db()->inTransaction()) db()->rollBack(); } catch (Throwable $ignored) { }
        throw $e;
    }
}
