<?php
declare(strict_types=1);
require_once __DIR__ . '/_core/bootstrap.php';

/**
 * Progressive installation wizard; the same endpoint also supports no-JS POSTs.
 *
 * When config.php does not exist yet, tests the database connection, writes
 * APP_ROOT/config.php with a fresh app_secret, creates tables, seeds initial
 * clinic settings/services, creates the first admin, and writes installed.lock.
 */

$storageDir = $CONFIG['storage_path'] ?? (APP_ROOT . '/storage');
$lockFile = $storageDir . '/installed.lock';
$configPath = APP_ROOT . '/config.php';
$alreadyInstalled = is_file($lockFile);
$errors = [];
$done = false;
$selfDeleted = false;
$generatedConfigPreview = '';

/** The operator provisions this secret outside the public wizard. */
function install_setup_token(): string
{
    global $CONFIG;
    $environmentToken = getenv('BAGHERI_INSTALL_TOKEN');
    $token = $environmentToken !== false && $environmentToken !== '' ? $environmentToken : ($CONFIG['install_token'] ?? '');
    return is_string($token) && preg_match('/\A[a-f0-9]{64}\z/i', $token) ? $token : '';
}

function install_request_authorized(): bool
{
    $expected = install_setup_token();
    $provided = $_POST['install_token'] ?? null;
    return $expected !== '' && is_string($provided) && hash_equals($expected, $provided);
}

function install_can_delete(string $lockFile): bool
{
    if (admin_logged_in()) {
        return true;
    }
    $receipt = $_SESSION['install_receipt'] ?? null;
    $completedAt = $_SESSION['install_completed_at'] ?? null;
    if (!is_string($receipt) || !is_int($completedAt) || $completedAt > time() || time() - $completedAt >= 900) {
        return false;
    }
    $lockHash = is_file($lockFile) ? @hash_file('sha256', $lockFile) : false;
    return is_string($lockHash) && hash_equals($lockHash, $receipt);
}

function install_detect_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
    $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/install.php')));
    $basePath = ($scriptDir === '/' || $scriptDir === '.' || $scriptDir === '\\') ? '' : rtrim($scriptDir, '/');
    return $scheme . '://' . $host . $basePath;
}

function install_render_config_php(array $cfg): string
{
    $driver = var_export((string) $cfg['driver'], true);
    $host = var_export((string) $cfg['mysql']['host'], true);
    $port = (int) $cfg['mysql']['port'];
    $db = var_export((string) $cfg['mysql']['db'], true);
    $user = var_export((string) $cfg['mysql']['user'], true);
    $pass = var_export((string) $cfg['mysql']['pass'], true);
    $baseUrl = var_export((string) $cfg['base_url'], true);
    $secret = var_export((string) $cfg['app_secret'], true);

    return <<<PHP
<?php
// Generated automatically by public_html/install.php. Never commit this file.
return [
    'driver'      => {$driver},
    'sqlite_path' => __DIR__ . '/storage/clinic.sqlite',
    'mysql'       => [
        'host'    => {$host},
        'port'    => {$port},
        'db'      => {$db},
        'user'    => {$user},
        'pass'    => {$pass},
        'charset' => 'utf8mb4',
    ],
    'timezone'    => 'Asia/Tehran',
    'base_url'    => {$baseUrl},
    'debug'       => false,
    'app_secret'  => {$secret},
    'admin_session_idle_timeout' => 1800,
    'admin_session_absolute_timeout' => 28800,
    'log_path'    => __DIR__ . '/storage/logs/app.log',
    'rate_limit'  => ['max' => 5, 'window' => 3600],
    'otp_enabled'      => true,
    'otp_required'     => true,
    'otp_api_base'     => 'https://api.approagency.ir/api',
    'otp_package_name' => 'com.delfan.cinema',
    'otp_timeout'      => 12,
    'ai_enabled'  => false,
    'ai_base_url' => 'https://YOUR_GATEWAY/v1',
    'ai_api_key'  => 'YOUR_API_KEY_OR_PROXY_CLIENT_TOKEN',
    'ai_model'    => 'YOUR_MODEL_NAME',
    'ai_timeout'  => 22,
    'ai_max_tokens' => 500,
    'ai_daily_limit' => 100,
    'ai_session_limit' => 15,
    'ai_ip_limit' => 30,
    'ai_proxy_secret' => '',
];

PHP;
}

function install_test_connection(array $cfg, string &$errorOut): bool
{
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ];
    try {
        if ($cfg['driver'] === 'sqlite') {
            $dir = dirname($cfg['sqlite_path']);
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
                $errorOut = 'پوشه storage برای ساخت فایل دیتابیس SQLite قابل ایجاد نیست.';
                return false;
            }
            $connection = new PDO('sqlite:' . $cfg['sqlite_path'], null, null, $options);
            install_check_database($connection, 'sqlite');
            return true;
        }
        $m = $cfg['mysql'];
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $m['host'],
            (int) $m['port'],
            $m['db']
        );
        $connection = new PDO($dsn, $m['user'], $m['pass'], $options);
        install_check_database($connection, 'mysql');
        return true;
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        if (str_contains($msg, '1045') || stripos($msg, 'Access denied') !== false) {
            $errorOut = 'نام کاربری یا رمز عبور پایگاه داده نادرست است یا دسترسی کاربر به دیتابیس داده نشده است.';
        } elseif (str_contains($msg, '1049') || stripos($msg, 'Unknown database') !== false) {
            $errorOut = 'دیتابیسی با این نام پیدا نشد. ابتدا دیتابیس را در پنل هاست (cPanel/DirectAdmin) بسازید.';
        } elseif (str_contains($msg, '2002') || stripos($msg, 'refused') !== false || stripos($msg, 'getaddrinfo') !== false) {
            $errorOut = 'اتصال به سرور پایگاه داده برقرار نشد. هاست (معمولاً localhost) و پورت را بررسی کنید.';
        } else {
            $errorOut = 'خطا در اتصال به پایگاه داده: ' . $msg;
        }
        return false;
    } catch (RuntimeException $e) {
        $errorOut = 'این پایگاه داده خالی نیست یا شامل جدول‌های برنامهٔ دیگری است. یک دیتابیس خالی انتخاب کنید.';
        return false;
    }
}

/** Never install over another application's database. Partial clinic installs can retry. */
function install_check_database(PDO $connection, string $driver): void
{
    $tables = $driver === 'sqlite'
        ? $connection->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN)
        : $connection->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $allowed = ['services', 'appointments', 'settings', 'days_off', 'admins', 'login_attempts', 'ai_usage', 'schema_migrations', 'system_meta'];
    if (array_diff($tables, $allowed)) throw new RuntimeException('Database contains unrelated tables.');
}

/** Read-only connection check used by the database step, with the same authorization. */
if (!$alreadyInstalled && is_post() && ($_POST['action'] ?? '') === 'check_database') {
    if (!install_request_authorized()) json_out(['ok' => false, 'error' => 'توکن راه‌اندازی معتبر نیست.'], 403);
    if (!csrf_ok($_POST['csrf'] ?? '')) json_out(['ok' => false, 'error' => 'نشست منقضی شده است. صفحه را تازه کنید.'], 419);
    $driver = APP_CONFIGURED ? (string) $CONFIG['driver'] : (is_string($_POST['driver'] ?? null) ? $_POST['driver'] : '');
    $cfg = APP_CONFIGURED ? $CONFIG : [
        'driver' => $driver, 'sqlite_path' => APP_ROOT . '/storage/clinic.sqlite',
        'mysql' => ['host' => $_POST['db_host'] ?? '', 'port' => (int) ($_POST['db_port'] ?? 3306),
            'db' => $_POST['db_name'] ?? '', 'user' => $_POST['db_user'] ?? '', 'pass' => $_POST['db_pass'] ?? ''],
    ];
    if (!in_array($driver, ['mysql', 'sqlite'], true)) json_out(['ok' => false, 'error' => 'نوع پایگاه داده معتبر نیست.'], 422);
    if ($driver === 'mysql') {
        foreach (['host', 'db', 'user', 'pass'] as $key) {
            if (!is_string($cfg['mysql'][$key] ?? null)) json_out(['ok' => false, 'error' => 'اطلاعات پایگاه داده معتبر نیست.'], 422);
        }
        if (preg_match('/[\s;\x00]/', $cfg['mysql']['host'] . $cfg['mysql']['db']) || $cfg['mysql']['db'] === ''
            || $cfg['mysql']['port'] < 1 || $cfg['mysql']['port'] > 65535) json_out(['ok' => false, 'error' => 'هاست، پورت یا نام دیتابیس معتبر نیست.'], 422);
    }
    $error = '';
    if (!install_test_connection($cfg, $error)) json_out(['ok' => false, 'error' => $error], 422);
    json_out(['ok' => true, 'message' => 'اتصال برقرار است. جدول‌ها در مرحلهٔ نصب ساخته می‌شوند؛ مجوز CREATE DATABASE لازم نیست.']);
}

function install_ddl(string $driver): array
{
    if ($driver === 'sqlite') {
        return [
            "CREATE TABLE IF NOT EXISTS services (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                title TEXT NOT NULL,
                duration_min INTEGER NOT NULL DEFAULT 30,
                is_active INTEGER NOT NULL DEFAULT 1,
                sort INTEGER NOT NULL DEFAULT 0
            )",
            "CREATE INDEX IF NOT EXISTS idx_services_active_sort ON services(is_active, sort)",
            "CREATE TABLE IF NOT EXISTS appointments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                phone TEXT NOT NULL,
                service_id INTEGER NULL,
                slot_date TEXT NOT NULL,
                slot_time TEXT NOT NULL,
                note TEXT NULL,
                status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','confirmed','cancelled','done')),
                active_flag INTEGER NULL DEFAULT 1,
                source TEXT NOT NULL DEFAULT 'online',
                ip TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
            )",
            "CREATE UNIQUE INDEX IF NOT EXISTS uniq_slot ON appointments(slot_date, slot_time, active_flag)",
            "CREATE INDEX IF NOT EXISTS idx_appt_date_status ON appointments(slot_date, status)",
            "CREATE INDEX IF NOT EXISTS idx_appt_phone ON appointments(phone)",
            "CREATE INDEX IF NOT EXISTS idx_appt_created ON appointments(created_at)",
            "CREATE TABLE IF NOT EXISTS settings (skey TEXT PRIMARY KEY, svalue TEXT NULL)",
            "CREATE TABLE IF NOT EXISTS days_off (date TEXT PRIMARY KEY, reason TEXT NULL)",
            "CREATE TABLE IF NOT EXISTS admins (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE TABLE IF NOT EXISTS login_attempts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ip TEXT NOT NULL,
                username TEXT NOT NULL,
                attempted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )",
        ];
    }

    return [
        "CREATE TABLE IF NOT EXISTS services (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(120) NOT NULL,
            duration_min SMALLINT UNSIGNED NOT NULL DEFAULT 30,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort SMALLINT NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY idx_active_sort (is_active, sort)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS appointments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(120) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            service_id INT UNSIGNED NULL,
            slot_date DATE NOT NULL,
            slot_time TIME NOT NULL,
            note VARCHAR(500) NULL,
            status ENUM('pending','confirmed','cancelled','done') NOT NULL DEFAULT 'pending',
            active_flag TINYINT NULL DEFAULT 1,
            source VARCHAR(16) NOT NULL DEFAULT 'online',
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_slot (slot_date, slot_time, active_flag),
            KEY idx_date_status (slot_date, status),
            KEY idx_phone (phone),
            KEY idx_created (created_at),
            CONSTRAINT fk_appt_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS settings (
            skey VARCHAR(64) NOT NULL,
            svalue TEXT NULL,
            PRIMARY KEY (skey)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS days_off (
            date DATE NOT NULL,
            reason VARCHAR(190) NULL,
            PRIMARY KEY (date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS admins (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            username VARCHAR(60) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_username (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS login_attempts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ip VARCHAR(45) NOT NULL,
            username VARCHAR(60) NOT NULL,
            attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ip_time (ip, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
}

function install_seed_settings(array $overrides = []): void
{
    $clinic = clinic_data();
    $defaultName = (string) ($clinic['name_fa'] ?? 'کلینیک دندانپزشکی دکتر رضا باقری');
    $defaultDoctor = (string) ($clinic['doctor_fa'] ?? 'دکتر رضا باقری');
    $defaultSpec = (string) ($clinic['specialty_fa'] ?? 'دندانپزشکی تخصصی و زیبایی');
    $defaultAddr = (string) ($clinic['address_fa'] ?? '');
    $defaultPhoneFa = (string) ($clinic['phone1_fa'] ?? '۰۲۱-XXXXXXXX');
    $defaultPhone = (string) ($clinic['phone1'] ?? '');

    $nameFa = ($overrides['name_fa'] ?? '') !== '' ? $overrides['name_fa'] : $defaultName;
    $doctorFa = ($overrides['doctor_name'] ?? '') !== '' ? $overrides['doctor_name'] : $defaultDoctor;
    $specFa = ($overrides['specialty_fa'] ?? '') !== '' ? $overrides['specialty_fa'] : $defaultSpec;
    $addrFa = ($overrides['address_fa'] ?? '') !== '' ? $overrides['address_fa'] : $defaultAddr;
    $phoneRaw = ($overrides['phone1'] ?? '') !== '' ? $overrides['phone1'] : $defaultPhone;
    $phoneFa = ($overrides['phone1_fa'] ?? '') !== ''
        ? $overrides['phone1_fa']
        : ($phoneRaw !== '' ? fa_digits($phoneRaw) : $defaultPhoneFa);

    $addressPending = !empty($clinic['address_pending']);
    if ($addrFa !== '' && $addrFa !== $defaultAddr && !str_contains($addrFa, 'در انتظار تأیید')) {
        $addressPending = false;
    }

    $seoTitle = ($nameFa !== $defaultName)
        ? ($nameFa . ' | رزرو نوبت آنلاین')
        : (string) ($clinic['seo']['title'] ?? ($nameFa . ' | رزرو نوبت آنلاین'));

    $map = [
        'name_fa'               => $nameFa,
        'doctor_name'           => $doctorFa,
        'specialty_fa'          => $specFa,
        'address_fa'            => $addrFa,
        'phone1_fa'             => $phoneFa,
        'phone1'                => $phoneRaw,
        'phone2_fa'             => (string) ($clinic['phone2_fa'] ?? ''),
        'phone2'                => (string) ($clinic['phone2'] ?? ''),
        'whatsapp'              => (string) ($clinic['whatsapp'] ?? ''),
        'instagram'             => (string) ($clinic['instagram'] ?? ''),
        'hours_text_fa'         => (string) ($clinic['hours_text_fa'] ?? ''),
        'lat'                   => $clinic['lat'] !== null ? (string) $clinic['lat'] : '',
        'lng'                   => $clinic['lng'] !== null ? (string) $clinic['lng'] : '',
        'map_query'             => (string) ($clinic['map_query'] ?? ''),
        'weekly_hours'          => json_encode($clinic['weekly_hours'] ?? [], JSON_UNESCAPED_UNICODE),
        'slot_minutes'          => (string) ($clinic['slot_minutes'] ?? 30),
        'break_start'           => (string) ($clinic['break_start'] ?? ''),
        'break_end'             => (string) ($clinic['break_end'] ?? ''),
        'max_days_ahead'        => (string) ($clinic['max_days_ahead'] ?? 30),
        'council_code'          => (string) ($clinic['council_code'] ?? '58843'),
        'council_code_verified' => !empty($clinic['council_code_verified']) ? '1' : '0',
        'show_council_code'     => !empty($clinic['show_council_code']) ? '1' : '0',
        'address_pending'       => $addressPending ? '1' : '0',
        'hours_pending'         => !empty($clinic['hours_pending']) ? '1' : '0',
        'seo_title'             => $seoTitle,
        'seo_description'       => (string) ($clinic['seo']['description'] ?? ''),
        'otp_required'          => '1',
    ];
    foreach ($map as $key => $value) {
        setting_set($key, (string) $value);
    }
}

function install_update_seo_domain(string $baseUrl): void
{
    $clean = rtrim($baseUrl, '/');
    if ($clean === '') {
        return;
    }
    foreach (['robots.txt', 'sitemap.xml'] as $file) {
        $path = WEB_ROOT . '/' . $file;
        if (is_file($path) && is_writable($path)) {
            $raw = @file_get_contents($path);
            if (is_string($raw)) {
                @file_put_contents($path, str_replace(['https://baghericlinic.com', 'https://bagheri-clinic.ir'], $clean, $raw), LOCK_EX);
            }
        }
    }
}

$clinicDefaults = clinic_data();
$detectedBaseUrl = install_detect_base_url();

if ($alreadyInstalled && is_post() && (string) ($_POST['action'] ?? '') === 'self_delete') {
    if (!install_can_delete($lockFile)) {
        http_response_code(403);
        $errors[] = 'برای حذف فایل نصب، ابتدا وارد پنل مدیریت شوید.';
    } elseif (!csrf_ok($_POST['csrf'] ?? '')) {
        $errors[] = 'نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.';
    } elseif (@unlink(__FILE__)) {
        $selfDeleted = true;
        unset($_SESSION['install_receipt'], $_SESSION['install_completed_at']);
    } else {
        $errors[] = 'حذف خودکار فایل install.php به دلیل سطح دسترسی سرور ممکن نشد. لطفاً آن را دستی از File Manager حذف کنید.';
    }
}

if (!$alreadyInstalled && is_post()) {
    if (!install_request_authorized()) {
        http_response_code(403);
        $errors[] = 'توکن راه‌اندازی معتبر نیست. توکن را از تنظیمات خصوصی سرور دریافت کنید.';
    }
    if (!csrf_ok($_POST['csrf'] ?? '')) {
        $errors[] = 'نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.';
    }

    $username = trim(str_replace("\0", '', (string) ($_POST['username'] ?? '')));
    $password = str_replace("\0", '', (string) ($_POST['password'] ?? ''));
    $confirm  = str_replace("\0", '', (string) ($_POST['password_confirm'] ?? ''));

    if (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $username)) {
        $errors[] = 'نام کاربری باید ۳ تا ۳۰ کاراکتر و فقط شامل حروف انگلیسی، عدد، نقطه، خط تیره یا زیرخط باشد.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'رمز عبور باید حداقل ۸ کاراکتر باشد.';
    }
    if ($password !== $confirm) {
        $errors[] = 'تکرار رمز عبور مطابقت ندارد.';
    }

    $overrides = [
        'name_fa'      => normalize_text((string) ($_POST['name_fa'] ?? ''), 190),
        'doctor_name'  => normalize_text((string) ($_POST['doctor_name'] ?? ''), 190),
        'specialty_fa' => normalize_text((string) ($_POST['specialty_fa'] ?? ''), 190),
        'address_fa'   => normalize_text((string) ($_POST['address_fa'] ?? ''), 250),
        'phone1'       => normalize_phone((string) ($_POST['phone1'] ?? '')),
        'phone1_fa'    => normalize_text((string) ($_POST['phone1_fa'] ?? ''), 40),
    ];

    if ($overrides['phone1'] !== '' && !preg_match('/^0\d{9,11}$/', $overrides['phone1'])) {
        $errors[] = 'شماره تماس قابل شماره‌گیری باید با ۰ شروع شود و ۱۰ تا ۱۲ رقم باشد (یا فعلاً خالی بگذارید).';
    }

    $installGuard = null;
    $installationPdo = null;
    $installationTransaction = false;
    $installationLockCreated = false;
    $installationLockHandle = null;
    if (!$errors) {
        try {
            if (!is_dir($storageDir) && !@mkdir($storageDir, 0775, true) && !is_dir($storageDir)) {
                throw new RuntimeException('Installation storage is not writable.');
            }
            $installGuard = @fopen($storageDir . '/install.guard', 'c+');
            if (!$installGuard || !flock($installGuard, LOCK_EX)) {
                throw new RuntimeException('Installation storage is not writable.');
            }
            clearstatcache(true, $lockFile);
            clearstatcache(true, $configPath);
            if (file_exists($lockFile)) {
                throw new RuntimeException('Installation already completed.');
            }
            // Another request may have created config.php while we waited.
            if (!APP_CONFIGURED && file_exists($configPath)) {
                throw new RuntimeException('Configuration changed. Reload the installer.');
            }
            if (!extension_loaded('mbstring') || !extension_loaded('openssl') || !extension_loaded('curl') || !extension_loaded('zip')) {
                throw new RuntimeException('Required PHP extensions are missing.');
            }

            if (!APP_CONFIGURED) {
                $driver = (string) ($_POST['driver'] ?? 'mysql');
                if (!in_array($driver, ['mysql', 'sqlite'], true)) {
                    $errors[] = 'نوع پایگاه داده معتبر نیست.';
                }
                $dbHost = trim(str_replace("\0", '', (string) ($_POST['db_host'] ?? 'localhost')));
                $dbPort = (int) en_digits((string) ($_POST['db_port'] ?? '3306'));
                $dbName = trim(str_replace("\0", '', (string) ($_POST['db_name'] ?? '')));
                $dbUser = trim(str_replace("\0", '', (string) ($_POST['db_user'] ?? '')));
                $dbPass = str_replace("\0", '', (string) ($_POST['db_pass'] ?? ''));
                $baseUrl = rtrim(trim(str_replace("\0", '', (string) ($_POST['base_url'] ?? $detectedBaseUrl))), '/');

                if ($baseUrl === '' || !preg_match('#^https?://#i', $baseUrl) || !filter_var($baseUrl, FILTER_VALIDATE_URL)) {
                    $errors[] = 'نشانی سایت (URL) معتبر نیست؛ باید با http:// یا https:// شروع شود.';
                }
                if ($driver === 'mysql') {
                    if ($dbHost === '' || preg_match('/[\s;]/', $dbHost)) {
                        $errors[] = 'هاست پایگاه داده معتبر نیست (معمولاً localhost).';
                    }
                    if ($dbPort < 1 || $dbPort > 65535) {
                        $errors[] = 'پورت پایگاه داده باید بین ۱ تا ۶۵۵۳۵ باشد.';
                    }
                    if ($dbName === '' || preg_match('/[\s;]/', $dbName)) {
                        $errors[] = 'نام پایگاه داده (Database Name) معتبر نیست.';
                    }
                    if ($dbUser === '') {
                        $errors[] = 'نام کاربری پایگاه داده را وارد کنید.';
                    }
                }

                if (!$errors) {
                    $newConfig = [
                        'driver'      => $driver,
                        'sqlite_path' => APP_ROOT . '/storage/clinic.sqlite',
                        'mysql'       => [
                            'host' => $dbHost, 'port' => $dbPort, 'db' => $dbName,
                            'user' => $dbUser, 'pass' => $dbPass, 'charset' => 'utf8mb4',
                        ],
                        'timezone'    => 'Asia/Tehran',
                        'base_url'    => $baseUrl,
                        'debug'       => false,
                        'app_secret'  => bin2hex(random_bytes(32)),
                        'log_path'    => APP_ROOT . '/storage/logs/app.log',
                        'rate_limit'  => ['max' => 5, 'window' => 3600],
                        'otp_enabled' => true,
                        'otp_required' => true,
                        'otp_api_base' => 'https://api.approagency.ir/api',
                        'otp_package_name' => 'com.delfan.cinema',
                        'otp_timeout' => 12,
                    ];
                    $connErr = '';
                    if (!install_test_connection($newConfig, $connErr)) {
                        $errors[] = $connErr;
                    } else {
                        $configCode = install_render_config_php($newConfig);
                        $temporaryConfig = $configPath . '.' . bin2hex(random_bytes(8)) . '.tmp';
                        try {
                            $written = @file_put_contents($temporaryConfig, $configCode, LOCK_EX);
                            @chmod($temporaryConfig, 0640);
                            if ($written !== strlen($configCode) || file_exists($configPath) || !@rename($temporaryConfig, $configPath)) {
                                $generatedConfigPreview = $configCode;
                                $errors[] = 'اتصال به دیتابیس برقرار شد، اما سرور اجازه ساخت فایل config.php در مسیر بالادست public_html را نداد. محتوای زیر را در config.php ذخیره کنید و دوباره روی دکمه نصب بزنید.';
                            } else {
                                $CONFIG = $newConfig;
                            }
                        } finally {
                            if (is_file($temporaryConfig)) @unlink($temporaryConfig);
                        }
                    }
                }
            }

            if (!$errors) {
                $installationPdo = db();
                $driver = db_driver();
                install_check_database($installationPdo, $driver);
                // MySQL DDL commits implicitly; keep it outside the data transaction.
                foreach (install_ddl($driver) as $sql) {
                    $installationPdo->exec($sql);
                }
                require_once APP_ROOT . '/lib/ai.php';
                if (!chat_schema_ready()) {
                    throw new RuntimeException('Assistant schema unavailable.');
                }
                require_once APP_ROOT . '/lib/migrations.php';
                app_migrate($installationPdo, $driver, app_migrations());

                $adminCount = (int) $installationPdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
                if ($adminCount > 0) {
                    $errors[] = 'قبلاً یک مدیر ساخته شده است. نصب دوباره مجاز نیست؛ وارد پنل مدیریت شوید و فایل نصب را حذف کنید.';
                } else {
                    if (!$installationPdo->beginTransaction()) {
                        throw new RuntimeException('Installation transaction could not be started.');
                    }
                    $installationTransaction = true;
                    $settingsCount = (int) $installationPdo->query('SELECT COUNT(*) FROM settings')->fetchColumn();
                    if ($settingsCount === 0) {
                        install_seed_settings($overrides);
                    }

                    $servicesCount = (int) $installationPdo->query('SELECT COUNT(*) FROM services')->fetchColumn();
                    if ($servicesCount === 0) {
                        $stmt = $installationPdo->prepare('INSERT INTO services (title, duration_min, is_active, sort) VALUES (?, ?, 1, ?)');
                        foreach (clinic_services() as $i => $service) {
                            $stmt->execute([
                                (string) ($service['title'] ?? ''),
                                max(10, (int) ($service['duration_min'] ?? 30)),
                                $i,
                            ]);
                        }
                    }

                    $ins = $installationPdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)');
                    $ins->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);

                    $lockContents = json_encode([
                        'installed_at' => date('c'),
                        'driver'       => $driver,
                        'admin'        => $username,
                        'nonce'        => bin2hex(random_bytes(16)),
                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    $installationLockHandle = @fopen($lockFile, 'x+b');
                    if (!$installationLockHandle) {
                        throw new RuntimeException('Installation lock could not be created.');
                    }
                    $installationLockCreated = true;
                    $offset = 0;
                    while ($offset < strlen($lockContents)) {
                        $written = @fwrite($installationLockHandle, substr($lockContents, $offset));
                        if ($written === false || $written === 0) {
                            throw new RuntimeException('Installation lock could not be saved.');
                        }
                        $offset += $written;
                    }
                    if (!@fflush($installationLockHandle)) {
                        throw new RuntimeException('Installation lock could not be flushed.');
                    }
                    $closed = @fclose($installationLockHandle);
                    $installationLockHandle = null;
                    if (!$closed || !$installationPdo->commit()) {
                        throw new RuntimeException('Installation could not be finalized.');
                    }
                    $installationTransaction = false;

                    $_SESSION['install_receipt'] = hash('sha256', $lockContents);
                    $_SESSION['install_completed_at'] = time();
                    $done = true;
                    if (!empty($CONFIG['base_url'])) {
                        install_update_seo_domain((string) $CONFIG['base_url']);
                    }
                    app_log('info', 'installation completed', ['driver' => $driver, 'admin' => $username]);
                }
            }
        } catch (Throwable $e) {
            if (is_resource($installationLockHandle)) {
                @fclose($installationLockHandle);
                $installationLockHandle = null;
            }
            if ($installationTransaction && $installationPdo instanceof PDO) {
                try {
                    if ($installationPdo->inTransaction() && $installationPdo->rollBack() && $installationLockCreated) {
                        // Remove only the lock created by this failed transaction.
                        @unlink($lockFile);
                    }
                } catch (Throwable $rollbackError) {
                    // Retain the lock if the database outcome cannot be confirmed.
                    app_log('error', 'installation rollback failed', ['type' => get_class($rollbackError)]);
                }
            }
            app_log('error', 'installation failed', ['error' => $e->getMessage()]);
            $errors[] = 'نصب ناموفق بود: ' . $e->getMessage();
        } finally {
            if (is_resource($installGuard)) {
                flock($installGuard, LOCK_UN);
                fclose($installGuard);
            }
        }
    }
}

$phpOk = version_compare(PHP_VERSION, '8.1.0', '>=');
$pdoDrivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
$hasMysql = in_array('mysql', $pdoDrivers, true);
$hasSqlite = in_array('sqlite', $pdoDrivers, true);
$configExists = APP_CONFIGURED || is_file($configPath);
$configuredDriver = $configExists ? ($CONFIG['driver'] ?? '') : '';
$driverOk = $configExists
    ? ($configuredDriver === 'sqlite' ? $hasSqlite : $hasMysql)
    : ($hasMysql || $hasSqlite);
$extOk = extension_loaded('mbstring') && extension_loaded('json') && extension_loaded('openssl') && extension_loaded('curl') && extension_loaded('zip');
$storageWritable = is_dir($storageDir) ? is_writable($storageDir) : is_writable(APP_ROOT);
$rootWritable = is_writable(APP_ROOT);
$setupTokenReady = install_setup_token() !== '';
$canRunInstall = $phpOk && $driverOk && $extOk && $storageWritable && $setupTokenReady;
$installedNow = $alreadyInstalled || $done;
$canDelete = $installedNow && install_can_delete($lockFile);
$selectedDriver = (string) ($_POST['driver'] ?? ($hasMysql ? 'mysql' : 'sqlite'));
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>نصب سایت کلینیک دندانپزشکی</title>
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="assets/css/admin.css">
<style>
.install-sec{margin:18px 0 10px;padding-top:14px;border-top:1px solid var(--gray);font-size:15px;font-weight:900;color:var(--ink)}
.ltr{direction:ltr;text-align:left}
.btn-row{display:flex;gap:10px;flex-wrap:wrap;margin-top:14px}
.code-box{width:100%;min-height:190px;font-family:Consolas,monospace;font-size:12px;direction:ltr;text-align:left;background:#f4f6f7;border:1.5px solid var(--gray);border-radius:11px;padding:10px 12px;color:var(--ink)}
.install-steps{display:flex;list-style:none;gap:8px;flex-wrap:wrap;padding:0;margin:18px 0}.install-steps li{padding:6px 10px;border-radius:8px;background:var(--bg);font-size:12px}.install-steps [aria-current]{background:var(--accent);color:#fff}fieldset.install-step{border:0;padding:0;margin:0;min-width:0}.install-step[hidden]{display:none}.install-review{line-height:2;font-size:14px}.install-feedback{white-space:pre-line}
</style>
</head>
<body>
<div class="install-wrap">
  <div class="install-card">
    <div class="brand"><span class="mark">🦷</span><span>راه‌انداز سیستم نوبت‌دهی کلینیک دندانپزشکی</span></div>

    <?php if ($selfDeleted): ?>
      <h1>فایل نصب با موفقیت حذف شد</h1>
      <div class="alert info">نصب کامل و امن شد. اکنون می‌توانید وارد پنل مدیریت شوید یا سایت را ببینید.</div>
      <div class="btn-row">
        <a class="abtn primary" href="admin/login.php">ورود به پنل مدیریت</a>
        <a class="abtn" href="index.php">مشاهده سایت</a>
      </div>

    <?php elseif ($installedNow): ?>
      <h1><?= $done ? 'نصب با موفقیت انجام شد' : 'نصب قبلاً انجام شده است' ?></h1>
      <?php if ($done): ?>
        <div class="alert info">پیکربندی، جدول‌های پایگاه داده، خدمات اولیه و حساب مدیر با موفقیت ساخته شدند. برای امنیت، فایل <span class="mono" style="padding:2px 6px">install.php</span> را از سرور حذف کنید.</div>
      <?php else: ?>
        <div class="alert">این نصب قبلاً کامل شده و قفل نصب فعال است. برای امنیت، فایل <span class="mono" style="padding:2px 6px">public_html/install.php</span> را حذف کنید.</div>
      <?php endif; ?>

      <div class="btn-row">
        <a class="abtn primary" href="admin/login.php">ورود به پنل مدیریت</a>
        <a class="abtn" href="index.php">مشاهده سایت</a>
        <?php if ($canDelete): ?><form method="post" style="margin:0" onsubmit="return confirm('فایل install.php برای همیشه از هاست حذف شود؟')">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="self_delete">
          <button class="abtn danger" type="submit">حذف خودکار install.php</button>
        </form><?php endif; ?>
      </div>
      <?php foreach ($errors as $error): ?><div class="alert"><?= e($error) ?></div><?php endforeach; ?>

    <?php else: ?>
      <h1>نصب خودکار (بدون تنظیم دستی فایل‌ها)</h1>
      <p class="sub">مشخصات پایگاه داده، کلینیک و مدیر را وارد کنید تا <span class="mono" style="padding:1px 6px">config.php</span> و جدول‌ها به‌صورت خودکار ساخته شوند.</p>

      <ul class="checklist">
        <li><span>نسخه PHP 8.1+</span><span class="<?= $phpOk ? 'ok' : 'bad' ?>"><?= e(PHP_VERSION) ?></span></li>
        <li><span>درایورهای PDO (<?= e(implode(' / ', array_filter([$hasMysql ? 'MySQL' : '', $hasSqlite ? 'SQLite' : ''])) ?: 'هیچ‌کدام') ?>)</span><span class="<?= $driverOk ? 'ok' : 'bad' ?>"><?= $driverOk ? 'آماده' : 'نیاز به بررسی' ?></span></li>
        <li><span>افزونه‌های mbstring / json / openssl / curl / zip</span><span class="<?= $extOk ? 'ok' : 'bad' ?>"><?= $extOk ? 'فعال' : 'ناقص' ?></span></li>
        <li><span>پوشه storage قابل نوشتن</span><span class="<?= $storageWritable ? 'ok' : 'bad' ?>"><?= $storageWritable ? 'بله' : 'نه' ?></span></li>
        <li>
          <span>فایل تنظیمات (config.php)</span>
          <?php if ($configExists): ?>
            <span class="ok">پیدا شد (آماده استفاده)</span>
          <?php elseif ($rootWritable): ?>
            <span class="ok">آماده ساخت خودکار</span>
          <?php else: ?>
            <span class="bad">پوشه بالادست قابل نوشتن نیست (کپی دستی در مرحله آخر)</span>
          <?php endif; ?>
        </li>
      </ul>

      <?php foreach ($errors as $error): ?><div class="alert"><?= e($error) ?></div><?php endforeach; ?>

      <?php if (!$setupTokenReady): ?>
        <div class="alert">پیش از نصب، یک توکن تصادفی ۶۴ رقمی هگز در متغیر محیطی BAGHERI_INSTALL_TOKEN یا گزینه install_token در config.php خصوصی سرور تنظیم کنید. روش ساخت توکن در README آمده است.</div>
      <?php endif; ?>

      <?php if ($generatedConfigPreview !== ''): ?>
        <div class="field">
          <span>محتوای تولیدشده برای config.php (در مسیر یک پوشه بالاتر از public_html ذخیره کنید):</span>
          <textarea class="code-box" readonly onclick="this.select()"><?= e($generatedConfigPreview) ?></textarea>
        </div>
      <?php endif; ?>

      <?php if ($canRunInstall): ?>
      <form method="post" autocomplete="off" id="install-form" data-configured="<?= $configExists ? '1' : '0' ?>">
        <ol class="install-steps" aria-label="مراحل نصب"><li>۱. دسترسی</li><li>۲. پایگاه داده</li><li>۳. کلینیک و مدیر</li><li>۴. نصب</li></ol>
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <fieldset class="install-step" data-step="0"><legend class="install-sec">۱. تأیید دسترسی راه‌اندازی</legend>
        <label class="field"><span>توکن راه‌اندازی خصوصی سرور</span><input class="ltr" type="password" name="install_token" required minlength="64" maxlength="64" autocomplete="off"><span class="hint">توکن را از تنظیمات خصوصی هاست وارد کنید.</span></label>
        </fieldset>
        <fieldset class="install-step" data-step="1"><legend class="install-sec">۲. اتصال پایگاه داده</legend>
        <p class="hint">از یک دیتابیس خالیِ ساخته‌شده در cPanel یا DirectAdmin استفاده کنید. نصب جدول‌ها را خودکار می‌سازد و به مجوز CREATE DATABASE نیاز ندارد.</p>

        <?php if (!$configExists): ?>
          <div class="install-sec">۱. اتصال به پایگاه داده</div>
          <label class="field">
            <span>نوع پایگاه داده</span>
            <select name="driver" id="inst-driver">
              <?php if ($hasMysql): ?><option value="mysql" <?= $selectedDriver === 'mysql' ? 'selected' : '' ?>>MySQL / MariaDB (هاست اشتراکی cPanel / DirectAdmin)</option><?php endif; ?>
              <?php if ($hasSqlite): ?><option value="sqlite" <?= $selectedDriver === 'sqlite' ? 'selected' : '' ?>>SQLite (بدون نیاز به ساخت دیتابیس جدا — تست / سبک)</option><?php endif; ?>
            </select>
          </label>

          <div id="mysql-fields">
            <div class="grid2">
              <label class="field"><span>هاست دیتابیس</span><input class="ltr" name="db_host" value="<?= e($_POST['db_host'] ?? 'localhost') ?>" placeholder="localhost"></label>
              <label class="field"><span>پورت</span><input class="ltr" name="db_port" value="<?= e($_POST['db_port'] ?? '3306') ?>" placeholder="3306"></label>
            </div>
            <div class="grid2">
              <label class="field"><span>نام پایگاه داده (DB Name)</span><input class="ltr" name="db_name" value="<?= e($_POST['db_name'] ?? '') ?>" placeholder="cpaneluser_bagheri"></label>
              <label class="field"><span>نام کاربری دیتابیس (DB User)</span><input class="ltr" name="db_user" value="<?= e($_POST['db_user'] ?? '') ?>" placeholder="cpaneluser_bagheri"></label>
            </div>
            <label class="field"><span>رمز عبور دیتابیس</span><input class="ltr" type="password" name="db_pass" value="" autocomplete="new-password" placeholder="رمز دیتابیس ساخته‌شده در هاست"></label>
          </div>

          <label class="field">
            <span>نشانی نهایی سایت (URL)</span>
            <input class="ltr" name="base_url" required value="<?= e($_POST['base_url'] ?? $detectedBaseUrl) ?>" placeholder="https://baghericlinic.com">
            <span class="hint">به‌صورت خودکار از دامنه فعلی تشخیص داده شد؛ در صورت نیاز اصلاح کنید.</span>
          </label>
        <?php endif; ?>
        <?php if ($configExists): ?><div class="alert info">از اتصال <?= e($configuredDriver) ?> در config.php خصوصی استفاده می‌شود. اطلاعات ورود دیتابیس نمایش داده نمی‌شوند.</div><?php endif; ?>
        </fieldset>

        <fieldset class="install-step" data-step="2"><legend class="install-sec">۳. کلینیک و حساب مدیر</legend>
        <div class="install-sec"><?= $configExists ? '۱' : '۲' ?>. اطلاعات کلینیک</div>
        <div class="grid2">
          <label class="field"><span>نام کلینیک</span><input name="name_fa" required value="<?= e($_POST['name_fa'] ?? ($clinicDefaults['name_fa'] ?? 'کلینیک دندانپزشکی دکتر رضا باقری')) ?>"></label>
          <label class="field"><span>نام پزشک</span><input name="doctor_name" required value="<?= e($_POST['doctor_name'] ?? ($clinicDefaults['doctor_fa'] ?? 'دکتر رضا باقری')) ?>"></label>
        </div>
        <div class="grid2">
          <label class="field"><span>تخصص / زیرعنوان</span><input name="specialty_fa" value="<?= e($_POST['specialty_fa'] ?? ($clinicDefaults['specialty_fa'] ?? '')) ?>"></label>
          <label class="field"><span>تلفن تماس (اختیاری)</span><input class="ltr" name="phone1" value="<?= e($_POST['phone1'] ?? ($clinicDefaults['phone1'] ?? '')) ?>" placeholder="02144200000"></label>
        </div>
        <label class="field"><span>نشانی کلینیک (بعداً از پنل هم قابل ویرایش است)</span><input name="address_fa" value="<?= e($_POST['address_fa'] ?? ($clinicDefaults['address_fa'] ?? '')) ?>"></label>

        <div class="install-sec"><?= $configExists ? '۲' : '۳' ?>. ساخت حساب مدیر</div>
        <label class="field"><span>نام کاربری مدیر</span><input class="ltr" name="username" required value="<?= e($_POST['username'] ?? 'admin') ?>" placeholder="admin" maxlength="30"></label>
        <div class="grid2">
          <label class="field"><span>رمز عبور (حداقل ۸ کاراکتر)</span><input class="ltr" type="password" name="password" required minlength="8" autocomplete="new-password"></label>
          <label class="field"><span>تکرار رمز عبور</span><input class="ltr" type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></label>
        </div>
        </fieldset>
        <fieldset class="install-step" data-step="3"><legend class="install-sec">۴. بررسی و نصب نهایی</legend>
        <div id="install-review" class="install-review"></div>
        <p class="hint">با نصب، تنظیمات خصوصی، همهٔ جدول‌ها و حساب مدیر ساخته می‌شوند و نصب قفل می‌شود. اطلاعات اتصال و رمزها در خلاصه نمایش داده نمی‌شوند.</p>
        </fieldset>
        <p id="install-feedback" class="alert install-feedback" role="status" hidden></p>
        <div class="btn-row"><button class="abtn" type="button" id="install-back" hidden>مرحله قبل</button><button class="abtn primary" type="button" id="install-next" hidden>ادامه</button></div>

        <button class="abtn primary" id="install-submit" type="submit" style="width:100%;min-height:48px;margin-top:6px">پیکربندی خودکار و نصب نهایی</button>
      </form>
      <script src="assets/js/install.js" defer></script>
      <?php else: ?>
        <div class="alert">تا رفع موارد قرمز در فهرست بالا، نصب غیرفعال است.</div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
