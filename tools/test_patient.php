<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !getenv('BAGHERI_TEST_CONFIG')) exit(1);
require __DIR__ . '/../public_html/_core/bootstrap.php';
if (empty($CONFIG['test_mode']) || !otp_is_required()) exit(1);
$fixture = json_decode(file_get_contents($CONFIG['storage_path'] . '/patient-fixture.json'), true, 32, JSON_THROW_ON_ERROR);
$base = rtrim((string) getenv('E2E_BASE_URL'), '/');
$checks = 0;
function patient_check(string $label, bool $condition): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL patient: ' . $label);
    $checks++; echo 'PASS: ' . $label . PHP_EOL;
}
function patient_http(string $path, array &$session, ?array $body = null): array {
    global $base;
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 10]);
    if (isset($session['cookie'])) curl_setopt($curl, CURLOPT_COOKIE, $session['cookie']);
    if ($body !== null) curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE)]);
    $raw = curl_exec($curl);
    if (!is_string($raw)) throw new RuntimeException('Patient test request failed: ' . curl_error($curl));
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE); $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $headers = substr($raw, 0, $size); $text = substr($raw, $size);
    if (preg_match('/Set-Cookie:\s*(bagheri_sid=[^;]+)/i', $headers, $cookie)) $session['cookie'] = $cookie[1];
    $data = json_decode($text, true);
    if (isset($data['csrf'])) $session['csrf'] = $data['csrf'];
    return ['status' => $status, 'data' => $data, 'text' => $text, 'headers' => $headers];
}
function patient_session(): array {
    $session = []; patient_http('/api/patient-appointments.php', $session); return $session;
}
function patient_post(string $path, array &$session, array $body): array {
    return patient_http($path, $session, $body + ['csrf' => $session['csrf'], 'website' => '']);
}
function patient_limits(): void {
    global $CONFIG;
    foreach (glob($CONFIG['storage_path'] . '/ratelimit/*.json') ?: [] as $file) unlink($file);
}
function patient_mock(string $mode = ''): void {
    global $CONFIG;
    file_put_contents($CONFIG['storage_path'] . '/otp-mock-mode', $mode);
}
function patient_login(string $mobile): array {
    $session = patient_session();
    if (patient_post('/api/otp-send.php', $session, ['mobile' => $mobile])['status'] !== 200) throw new RuntimeException('Fixture OTP send failed.');
    if (patient_post('/api/otp-verify.php', $session, ['mobile' => $mobile, 'code' => '123456'])['status'] !== 200) throw new RuntimeException('Fixture OTP verify failed.');
    return $session;
}
try {
    patient_limits(); patient_mock();
    $mobile = $fixture['mobile']; $ids = $fixture['ids'];
    $session = patient_session();
    patient_check('anonymous listing returns login state without patient data', patient_http('/api/patient-appointments.php', $session)['data']['logged_in'] === false);
    patient_check('OTP send requires CSRF', patient_post('/api/otp-send.php', $session, ['csrf' => 'bad', 'mobile' => $mobile])['status'] === 419);
    patient_check('OTP verify requires CSRF', patient_post('/api/otp-verify.php', $session, ['csrf' => 'bad', 'mobile' => $mobile, 'code' => '123456'])['status'] === 419);
    patient_check('OTP rejects array mobile input safely', patient_post('/api/otp-send.php', $session, ['mobile' => [$mobile]])['status'] === 422);
    patient_check('verification requires a challenge requested by this session', patient_post('/api/otp-verify.php', $session, ['mobile' => $mobile, 'code' => '123456'])['status'] === 409);
    $sent = patient_post('/api/otp-send.php', $session, ['mobile' => fa_digits($mobile)]);
    patient_check('Persian mobile can receive an OTP', $sent['status'] === 200 && $sent['data']['cooldown'] === 60);
    $resend = patient_post('/api/otp-send.php', $session, ['mobile' => $mobile]);
    patient_check('resend cooldown enforced by server with Retry-After', $resend['status'] === 429 && $resend['data']['cooldown'] > 0 && str_contains($resend['headers'], 'Retry-After:'));
    $pending = patient_http('/api/patient-appointments.php', $session);
    patient_check('reload restores pending phone and resend cooldown', $pending['data']['otp_pending']['mobile'] === $mobile && $pending['data']['otp_pending']['cooldown'] > 0);
    $foreignSession = patient_session();
    patient_check('challenge cannot cross sessions', patient_post('/api/otp-verify.php', $foreignSession, ['mobile' => $mobile, 'code' => '123456'])['status'] === 409);
    patient_limits();
    patient_check('challenge cannot verify a different phone', patient_post('/api/otp-verify.php', $session, ['mobile' => $fixture['other_mobile'], 'code' => '123456'])['status'] === 409);
    foreach (['unavailable', 'invalid-json'] as $mode) {
        patient_mock($mode);
        patient_check('OTP verification ' . $mode . ' fails without granting access', patient_post('/api/otp-verify.php', $session, ['mobile' => $mobile, 'code' => '123456'])['status'] === 503 && !patient_http('/api/patient-appointments.php', $session)['data']['logged_in']);
    }
    patient_mock(); patient_limits();
    foreach (['000000' => 422, '111111' => 422, '222222' => 502, '333333' => 502] as $code => $status) {
        patient_check('invalid/expired/incomplete/mismatched OTP response ' . $code . ' is rejected', patient_post('/api/otp-verify.php', $session, ['mobile' => $mobile, 'code' => (string) $code])['status'] === $status);
    }
    patient_limits();
    $oldCookie = $session['cookie']; $oldCsrf = $session['csrf'];
    $verified = patient_post('/api/otp-verify.php', $session, ['mobile' => $mobile, 'code' => '۱۲۳۴۵۶']);
    patient_check('valid Persian OTP establishes the verified patient', $verified['status'] === 200 && $verified['data']['patient']['mobile'] === $mobile);
    patient_check('patient login rotates session ID and CSRF', $oldCookie !== $session['cookie'] && $oldCsrf !== $session['csrf']);
    patient_check('provider access token never reaches the browser', !str_contains($verified['text'], 'FIXTURE_TOKEN'));
    $replay = ['cookie' => $oldCookie];
    patient_check('old pre-login session cookie cannot view appointments', patient_http('/api/patient-appointments.php', $replay)['data']['logged_in'] === false);
    patient_limits();
    patient_check('consumed OTP challenge cannot be reused', patient_post('/api/otp-verify.php', $session, ['mobile' => $mobile, 'code' => '123456'])['status'] === 409);
    $list = patient_http('/api/patient-appointments.php', $session)['data'];
    $listedIds = array_column($list['appointments'], 'id');
    patient_check('dashboard lists owned appointments only', count($listedIds) === 5 && !in_array($ids['other'], $listedIds, true));
    $byId = array_column($list['appointments'], null, 'id');
    patient_check('only a future pending appointment offers cancellation', $byId[$ids['pending']]['can_cancel'] && !array_filter(array_diff_key($byId, [$ids['pending'] => true]), static fn(array $row) => $row['can_cancel']));
    patient_check('cancellation rejects missing CSRF', patient_post('/api/patient-appointments.php', $session, ['csrf' => 'bad', 'action' => 'cancel', 'id' => $ids['pending']])['status'] === 419);
    patient_check('cancellation rejects another patient ownership', patient_post('/api/patient-appointments.php', $session, ['action' => 'cancel', 'id' => $ids['other']])['status'] === 404);
    foreach (['confirmed', 'done', 'cancelled', 'past'] as $status) {
        patient_check($status . ' appointment cannot be cancelled by patient', patient_post('/api/patient-appointments.php', $session, ['action' => 'cancel', 'id' => $ids[$status]])['status'] === 422);
    }
    patient_check('malformed cancellation ID rejected', patient_post('/api/patient-appointments.php', $session, ['action' => 'cancel', 'id' => []])['status'] === 404);
    $cancelled = patient_post('/api/patient-appointments.php', $session, ['action' => 'cancel', 'id' => $ids['pending']]);
    patient_check('owned future pending appointment can be cancelled', $cancelled['status'] === 200 && find_appointment($ids['pending'])['status'] === 'cancelled' && find_appointment($ids['pending'])['active_flag'] === null);
    patient_check('patient cancellation releases the booked slot', slot_is_available($fixture['date'], '09:00', 30));
    patient_check('repeat cancellation cannot change state again', patient_post('/api/patient-appointments.php', $session, ['action' => 'cancel', 'id' => $ids['pending']])['status'] === 422);
    $stmt = db()->prepare("UPDATE appointments SET status='pending',active_flag=1 WHERE id=?"); $stmt->execute([$ids['pending']]);
    // A confirmation after the list was rendered must win over stale patient UI.
    $stmt = db()->prepare("UPDATE appointments SET status='confirmed' WHERE id=?"); $stmt->execute([$ids['pending']]);
    patient_check('stale cancellation cannot overwrite admin confirmation', patient_post('/api/patient-appointments.php', $session, ['action' => 'cancel', 'id' => $ids['pending']])['status'] === 422 && find_appointment($ids['pending'])['status'] === 'confirmed');
    db()->prepare("UPDATE appointments SET status='pending' WHERE id=?")->execute([$ids['pending']]);
    $empty = patient_login('09123333333');
    patient_check('new patient dashboard has a truthful empty state', patient_http('/api/patient-appointments.php', $empty)['data']['appointments'] === []);
    $history = db()->prepare("INSERT INTO appointments (name,phone,slot_date,slot_time,status,active_flag,source) VALUES ('تست صفحه‌بندی',?,'2020-01-01','08:00','cancelled',NULL,'online')");
    for ($index = 0; $index < 23; $index++) $history->execute(['09123333333']);
    try {
        $firstPage = patient_http('/api/patient-appointments.php?page=1', $empty)['data'];
        $secondPage = patient_http('/api/patient-appointments.php?page=2', $empty)['data'];
        patient_check('patient history paginates without omitting or repeating owned records', count($firstPage['appointments']) === 20 && $firstPage['has_more'] && count($secondPage['appointments']) === 3 && !$secondPage['has_more'] && !array_intersect(array_column($firstPage['appointments'], 'id'), array_column($secondPage['appointments'], 'id')));
    } finally { db()->exec("DELETE FROM appointments WHERE name='تست صفحه‌بندی'"); }
    $booking = ['name' => 'بیمار تست امنیت', 'phone' => '09124444444', 'service_id' => 1, 'date' => $fixture['date'], 'time' => '15:00'];
    patient_check('verified phone cannot book for a different phone', patient_post('/api/book.php', $session, $booking)['status'] === 401);
    $oldCookie = $session['cookie']; $oldCsrf = $session['csrf'];
    patient_check('logout requires CSRF', patient_post('/api/patient-appointments.php', $session, ['csrf' => 'bad', 'action' => 'logout'])['status'] === 419);
    $logout = patient_post('/api/patient-appointments.php', $session, ['action' => 'logout']);
    patient_check('logout rotates ID and CSRF and clears patient access', $logout['status'] === 200 && $session['cookie'] !== $oldCookie && $session['csrf'] !== $oldCsrf && !patient_http('/api/patient-appointments.php', $session)['data']['logged_in']);
    $replay = ['cookie' => $oldCookie];
    patient_check('logged-out cookie cannot recover patient data', !patient_http('/api/patient-appointments.php', $replay)['data']['logged_in']);
    patient_check('anonymous cancellation rejected', patient_post('/api/patient-appointments.php', $session, ['action' => 'cancel', 'id' => $ids['pending']])['status'] === 401);
    foreach (['unavailable' => 503, 'invalid-json' => 503, 'rejected' => 422, 'limited' => 429] as $mode => $status) {
        patient_limits(); patient_mock($mode); $failed = patient_session();
        $result = patient_post('/api/otp-send.php', $failed, ['mobile' => $mobile]);
        patient_check('provider ' . $mode . ' leaves patient unauthenticated', $result['status'] === $status && !patient_http('/api/patient-appointments.php', $failed)['data']['logged_in']);
    }
    patient_mock(); patient_limits();
    $limited = patient_session(); patient_post('/api/otp-send.php', $limited, ['mobile' => $mobile]);
    for ($attempt = 0; $attempt < 6; $attempt++) $denied = patient_post('/api/otp-verify.php', $limited, ['mobile' => $mobile, 'code' => '000000']);
    patient_check('OTP guessing is rate limited and never authenticates', $denied['status'] === 429 && !patient_http('/api/patient-appointments.php', $limited)['data']['logged_in']);
    echo "PASS: $checks patient API regressions.\n";
} finally {
    patient_mock(); patient_limits();
}
