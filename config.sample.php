<?php
// Copy this file to config.php (one level ABOVE public_html on the server)
// and fill in the real values. Never commit config.php.
return [
    // 'mysql' for production shared hosting, 'sqlite' for local testing.
    'driver'      => 'mysql',
    'sqlite_path' => __DIR__ . '/storage/clinic.sqlite',
    'mysql'       => [
        'host'    => 'localhost',
        'port'    => 3306,
        'db'      => 'cpaneluser_bagheri',
        'user'    => 'cpaneluser_bagheri',
        'pass'    => 'DB_PASSWORD_HERE',
        'charset' => 'utf8mb4',
    ],
    'timezone'    => 'Asia/Tehran',
    'base_url'    => 'https://baghericlinic.com',
    'debug'       => false,
    // Generate once: php -r "echo bin2hex(random_bytes(32));"
    'app_secret'  => 'GENERATE_A_LONG_RANDOM_SECRET',
    // First installation requires a separately generated 64-character hex
    // token here or in BAGHERI_INSTALL_TOKEN. Clear it after installation.
    'install_token' => '',
    'admin_session_idle_timeout' => 1800,     // 30 minutes without admin activity
    'admin_session_absolute_timeout' => 28800, // 8 hours, even with activity
    // Optional verification-key override; this path stays outside public_html.
    // 'update_public_key' => __DIR__ . '/lib/update-public.pem',
    'log_path'    => __DIR__ . '/storage/logs/app.log',
    'rate_limit'  => ['max' => 5, 'window' => 3600],
    // Patient SMS OTP verification (approagency.ir)
    'otp_enabled'      => true,
    'otp_required'     => true,
    'otp_api_base'     => 'https://api.approagency.ir/api',
    'otp_package_name' => 'com.delfan.cinema',
    'otp_timeout'      => 12,
    // All AI credentials stay here, outside public_html. No real secrets in git.
    'ai_enabled' => false,
    'ai_base_url' => 'https://YOUR_GATEWAY/v1',
    'ai_api_key' => 'YOUR_API_KEY_OR_PROXY_CLIENT_TOKEN',
    'ai_model' => 'YOUR_MODEL_NAME',
    'ai_timeout' => 22,
    'ai_max_tokens' => 500,
    'ai_daily_limit' => 100,
    'ai_session_limit' => 15, // messages/minute/session
    'ai_ip_limit' => 30, // requests/hour/IP
    'ai_proxy_secret' => '', // X-Clinic-Proxy-Secret, only for your own proxy
];
