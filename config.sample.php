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
    'base_url'    => 'https://bagheri-clinic.ir',
    'debug'       => false,
    // Generate once: php -r "echo bin2hex(random_bytes(32));"
    'app_secret'  => 'GENERATE_A_LONG_RANDOM_SECRET',
    'log_path'    => __DIR__ . '/storage/logs/app.log',
    'rate_limit'  => ['max' => 5, 'window' => 3600],
];
