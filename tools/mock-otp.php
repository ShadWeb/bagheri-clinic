<?php
declare(strict_types=1);
// Local SMS provider for isolated tests. Never deployed inside public_html.
if (PHP_SAPI !== 'cli-server' || !getenv('BAGHERI_TEST_CONFIG')) exit(1);
$config = require getenv('BAGHERI_TEST_CONFIG');
if (empty($config['test_mode']) || ($config['driver'] ?? '') !== 'sqlite') exit(1);
header('Content-Type: application/json; charset=utf-8');
$payload = json_decode((string) file_get_contents('php://input'), true);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$modeFile = $config['storage_path'] . '/otp-mock-mode';
$mode = is_file($modeFile) ? trim(file_get_contents($modeFile)) : '';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !in_array($path, ['/api/auth/login-otp', '/api/auth/check-otp'], true)) {
    http_response_code(404); echo '{"error":"not found"}'; exit;
}
if ($mode === 'unavailable') { http_response_code(503); echo '{"message":"unavailable"}'; exit; }
if ($mode === 'invalid-json') { echo '{broken'; exit; }
if ($mode === 'rejected') { echo '{"success":false}'; exit; }
if ($mode === 'limited') { http_response_code(429); echo '{"message":"limited"}'; exit; }
if ($path === '/api/auth/login-otp') {
    echo '{"success":true,"message":"sent"}'; exit;
}
if (in_array($payload['code'] ?? '', ['000000', '111111'], true)) {
    http_response_code(422); echo '{"message":"OTP not valid or expired"}'; exit;
}
if (($payload['code'] ?? '') === '222222') { echo '{"success":true}'; exit; }
if (($payload['code'] ?? '') === '333333') {
    echo '{"token":"FIXTURE_TOKEN_NEVER_RETURN_TO_BROWSER","user":{"mobile":"09129999999"}}'; exit;
}
if (($payload['code'] ?? '') !== '123456') {
    http_response_code(422); echo '{"message":"not valid"}'; exit;
}
echo json_encode(['token' => 'FIXTURE_TOKEN_NEVER_RETURN_TO_BROWSER', 'user' => ['id' => 7, 'mobile' => $payload['mobile'], 'full_name' => 'بیمار آزمایشی']], JSON_UNESCAPED_UNICODE);
