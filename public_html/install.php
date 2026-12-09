<?php
declare(strict_types=1);
require_once __DIR__ . '/_core/bootstrap.php';

/**
 * One-time installer.
 *
 * Creates tables, seeds settings/services from content/clinic.json, creates the
 * first admin and writes storage/installed.lock. Once locked, the form is
 * disabled — but delete this file from the server after a successful install.
 */

$lockFile = ($CONFIG['storage_path'] ?? (APP_ROOT . '/storage')) . '/installed.lock';
$alreadyInstalled = is_file($lockFile);
$errors = [];
$done = false;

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

function install_seed_settings(): void
{
    $clinic = clinic_data();
    $map = [
        'name_fa'               => (string) ($clinic['name_fa'] ?? 'کلینیک دندانپزشکی دکتر رضا باقری'),
        'doctor_name'           => (string) ($clinic['doctor_fa'] ?? 'دکتر رضا باقری'),
        'specialty_fa'          => (string) ($clinic['specialty_fa'] ?? 'دندانپزشکی تخصصی و زیبایی'),
        'address_fa'            => (string) ($clinic['address_fa'] ?? ''),
        'phone1_fa'             => (string) ($clinic['phone1_fa'] ?? '۰۲۱-XXXXXXXX'),
        'phone1'                => (string) ($clinic['phone1'] ?? ''),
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
        'address_pending'       => !empty($clinic['address_pending']) ? '1' : '0',
        'hours_pending'         => !empty($clinic['hours_pending']) ? '1' : '0',
        'seo_title'             => (string) ($clinic['seo']['title'] ?? 'کلینیک دندانپزشکی دکتر رضا باقری | رزرو نوبت آنلاین'),
        'seo_description'       => (string) ($clinic['seo']['description'] ?? ''),
    ];
    foreach ($map as $key => $value) {
        setting_set($key, (string) $value);
    }
}

if (!$alreadyInstalled && is_post()) {
    if (!csrf_ok($_POST['csrf'] ?? '')) {
        $errors[] = 'نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.';
    }
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $username)) {
        $errors[] = 'نام کاربری باید ۳ تا ۳۰ کاراکتر و فقط شامل حروف انگلیسی، عدد، نقطه، خط تیره یا زیرخط باشد.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'رمز عبور باید حداقل ۸ کاراکتر باشد.';
    }
    if ($password !== $confirm) {
        $errors[] = 'تکرار رمز عبور مطابقت ندارد.';
    }
    if (!APP_CONFIGURED) {
        $errors[] = 'فایل config.php وجود ندارد یا کامل نیست.';
    }

    if (!$errors) {
        $installGuard = @fopen(dirname($lockFile) . '/install.guard', 'c+');
        try {
            if (!$installGuard || !flock($installGuard, LOCK_EX)) throw new RuntimeException('Installation storage is not writable.');
            clearstatcache(true, $lockFile);
            if (is_file($lockFile)) throw new RuntimeException('Installation already completed.');
            if (!extension_loaded('mbstring') || !extension_loaded('openssl')) throw new RuntimeException('Required PHP extensions are missing.');
            $pdo = db();
            $driver = db_driver();
            foreach (install_ddl($driver) as $sql) {
                $pdo->exec($sql);
            }
            require_once APP_ROOT . '/lib/ai.php';
            if (!chat_schema_ready()) throw new RuntimeException('Assistant schema unavailable.');

            $adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
            if ($adminCount > 0) {
                $errors[] = 'قبلاً یک مدیر ساخته شده است. برای نصب مجدد، ابتدا رکورد مدیر را حذف کنید.';
            } else {
                $settingsCount = (int) $pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn();
                if ($settingsCount === 0) {
                    install_seed_settings();
                }

                $servicesCount = (int) $pdo->query('SELECT COUNT(*) FROM services')->fetchColumn();
                if ($servicesCount === 0) {
                    $stmt = $pdo->prepare('INSERT INTO services (title, duration_min, is_active, sort) VALUES (?, ?, 1, ?)');
                    foreach (clinic_services() as $i => $service) {
                        $stmt->execute([
                            (string) ($service['title'] ?? ''),
                            max(10, (int) ($service['duration_min'] ?? 30)),
                            $i,
                        ]);
                    }
                }

                $ins = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)');
                $ins->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);

                if (!is_dir(dirname($lockFile))) {
                    @mkdir(dirname($lockFile), 0775, true);
                }
                $locked = @file_put_contents($lockFile, json_encode([
                    'installed_at' => date('c'),
                    'driver'       => $driver,
                    'admin'        => $username,
                ], JSON_UNESCAPED_UNICODE));
                if ($locked === false) {
                    $errors[] = 'نصب انجام شد اما ساخت فایل قفل ممکن نشد. فایل install.php را دستی حذف کنید.';
                }
                $done = true;
                app_log('info', 'installation completed', ['driver' => $driver, 'admin' => $username]);
            }
        } catch (Throwable $e) {
            app_log('error', 'installation failed', ['error' => $e->getMessage()]);
            $errors[] = 'نصب ناموفق بود. تنظیمات اتصال، افزونه‌های PHP و مجوز نوشتن storage را بررسی کنید.';
        } finally {
            if (is_resource($installGuard)) { flock($installGuard, LOCK_UN); fclose($installGuard); }
        }
    }
}

$phpOk = version_compare(PHP_VERSION, '8.1.0', '>=');
$pdoDrivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
$driver = APP_CONFIGURED ? ($CONFIG['driver'] ?? '') : '';
$driverOk = $driver === 'sqlite' ? in_array('sqlite', $pdoDrivers, true) : in_array('mysql', $pdoDrivers, true);
$extOk = extension_loaded('mbstring') && extension_loaded('json') && extension_loaded('openssl');
$storageOk = is_dir(APP_ROOT . '/storage') && is_writable(APP_ROOT . '/storage');
$installedNow = $alreadyInstalled || $done;
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>نصب کلینیک دکتر باقری</title>
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="assets/css/admin.css">
</head>
<body>
<div class="install-wrap">
  <div class="install-card">
    <div class="brand"><span class="mark">🦷</span><span>نصب کلینیک دندانپزشکی دکتر باقری</span></div>

    <?php if ($installedNow): ?>
      <h1><?= $done ? 'نصب با موفقیت انجام شد' : 'نصب قبلاً انجام شده است' ?></h1>
      <?php if ($done): ?>
        <div class="alert info">مدیر ساخته شد. اکنون وارد پنل شوید و اطلاعات تماس، ساعت کاری و موقعیت را تکمیل کنید.</div>
      <?php else: ?>
        <div class="alert">این نصب قبلاً کامل شده و فایل قفل وجود دارد. برای امنیت، فایل <span class="mono">public_html/install.php</span> را از سرور حذف کنید.</div>
      <?php endif; ?>
      <?php if ($alreadyInstalled && !$done): ?>
        <p><a class="abtn primary" href="admin/login.php">ورود به پنل مدیریت</a></p>
      <?php else: ?>
        <p><a class="abtn primary" href="admin/login.php">ورود به پنل مدیریت</a></p>
        <p class="hint">یادآوری: فایل <span class="mono">install.php</span> را از سرور حذف کنید.</p>
      <?php endif; ?>
      <?php foreach ($errors as $error): ?><div class="alert"><?= e($error) ?></div><?php endforeach; ?>
    <?php else: ?>
      <h1>نصب یک‌مرحله‌ای</h1>
      <p class="sub">جدول‌ها ساخته می‌شوند، تنظیمات و خدمات از <span class="mono">content/clinic.json</span> خوانده می‌شوند و اولین مدیر ساخته می‌شود.</p>

      <ul class="checklist">
        <li><span>PHP 8.1+</span><span class="<?= $phpOk ? 'ok' : 'bad' ?>"><?= e(PHP_VERSION) ?></span></li>
        <li><span>افزونه PDO / درایور <?= e($driver ?: '—') ?></span><span class="<?= $driverOk && APP_CONFIGURED ? 'ok' : 'bad' ?>"><?= $driverOk && APP_CONFIGURED ? 'آماده' : 'بررسی شود' ?></span></li>
        <li><span>mbstring / json / openssl</span><span class="<?= $extOk ? 'ok' : 'bad' ?>"><?= $extOk ? 'فعال' : 'ناقص' ?></span></li>
        <li><span>پوشه storage قابل نوشتن</span><span class="<?= $storageOk ? 'ok' : 'bad' ?>"><?= $storageOk ? 'بله' : 'نه' ?></span></li>
        <li><span>فایل config.php</span><span class="<?= APP_CONFIGURED ? 'ok' : 'bad' ?>"><?= APP_CONFIGURED ? 'پیدا شد' : 'وجود ندارد' ?></span></li>
      </ul>

      <?php if (!APP_CONFIGURED): ?>
        <div class="alert">ابتدا <span class="mono">config.sample.php</span> را به <span class="mono">config.php</span> کپی کنید (یک پوشه بالاتر از public_html) و اطلاعات پایگاه داده را وارد کنید.</div>
      <?php endif; ?>
      <?php foreach ($errors as $error): ?><div class="alert"><?= e($error) ?></div><?php endforeach; ?>

      <?php if ($phpOk && $driverOk && $extOk && $storageOk && APP_CONFIGURED): ?>
      <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label class="field"><span>نام کاربری مدیر</span><input name="username" required value="<?= e($_POST['username'] ?? 'admin') ?>" placeholder="admin" maxlength="30"></label>
        <label class="field"><span>رمز عبور (حداقل ۸ کاراکتر)</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <label class="field"><span>تکرار رمز عبور</span><input type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></label>
        <button class="abtn primary" type="submit" style="width:100%;min-height:48px">ساخت جدول‌ها و مدیر</button>
      </form>
      <?php else: ?>
        <div class="alert">تا رفع موارد بالا، نصب غیرفعال است.</div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
