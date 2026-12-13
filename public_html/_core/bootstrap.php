<?php
declare(strict_types=1);

// Resolve paths: public_html/_core -> APP_ROOT is one level above public_html.
define('WEB_ROOT', dirname(__DIR__));
define('APP_ROOT', dirname(WEB_ROOT));
$release = json_decode((string) @file_get_contents(APP_ROOT . '/version.json'), true);
define('APP_VERSION', is_array($release) && preg_match('/\A\d+\.\d+\.\d+\z/', (string) ($release['version'] ?? '')) ? $release['version'] : '1.0.0');

$configFile = APP_ROOT . '/config.php';
$CONFIG = is_file($configFile) ? require $configFile : [];
if (!is_array($CONFIG)) {
    $CONFIG = [];
}
// CLI-only isolated fixtures. HTTP input can never select a configuration.
if (in_array(PHP_SAPI, ['cli', 'cli-server'], true) && getenv('BAGHERI_TEST_CONFIG')) {
    $testConfig = require getenv('BAGHERI_TEST_CONFIG');
    if (is_array($testConfig) && ($testConfig['driver'] ?? '') === 'sqlite' && !empty($testConfig['test_mode'])) {
        $CONFIG = $testConfig;
    }
}
define('APP_CONFIGURED', !empty($CONFIG['driver']));
require_once APP_ROOT . '/lib/maintenance.php';
app_update_request_lock();

$debug = !empty($CONFIG['debug']);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('display_startup_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
// Clinic dates and database timestamps are always interpreted in Tehran time.
// Do not allow a hosting panel or an incomplete config file to change booking
// boundaries, Jalali rendering, or rate-limit timestamps.
date_default_timezone_set('Asia/Tehran');

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('bagheri_sid');
    session_start();
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/settings.php';
require_once APP_ROOT . '/lib/jalali.php';
require_once __DIR__ . '/booking.php';
require_once __DIR__ . '/otp.php';
require_once __DIR__ . '/auth.php';

// Shared hosts must never expose stack traces or config paths on public API
// errors. Details are deliberately limited to exception class in the log.
set_exception_handler(static function (Throwable $exception): void {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . PHP_EOL);
        exit(1);
    }
    app_log('error', 'unhandled request exception', ['type' => get_class($exception)]);
    if (str_contains((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/api/')) {
        json_out(['ok' => false, 'error' => 'سرویس موقتاً در دسترس نیست. کمی بعد دوباره تلاش کنید.'], 503);
    }
    http_response_code(503);
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>سرویس موقتاً در دسترس نیست</title><p>سرویس موقتاً در دسترس نیست. کمی بعد دوباره تلاش کنید.</p></html>';
});

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header('Cache-Control: no-store, private');
}
