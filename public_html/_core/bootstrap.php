<?php
declare(strict_types=1);

// Resolve paths: public_html/_core -> APP_ROOT is one level above public_html.
define('WEB_ROOT', dirname(__DIR__));
define('APP_ROOT', dirname(WEB_ROOT));
define('APP_VERSION', '1.0.0');

$configFile = APP_ROOT . '/config.php';
$CONFIG = is_file($configFile) ? require $configFile : [];
if (!is_array($CONFIG)) {
    $CONFIG = [];
}
define('APP_CONFIGURED', !empty($CONFIG['driver']));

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
require_once __DIR__ . '/auth.php';

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}
