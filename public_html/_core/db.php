<?php
declare(strict_types=1);

/**
 * Shared PDO connection. SQLite locally, MySQL/MariaDB in production.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    global $CONFIG;
    if (empty($CONFIG['driver'])) {
        throw new RuntimeException('Database is not configured. Copy config.sample.php to config.php.');
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if ($CONFIG['driver'] === 'sqlite') {
        $path = $CONFIG['sqlite_path'] ?? (APP_ROOT . '/storage/clinic.sqlite');
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA journal_mode = WAL');
        return $pdo;
    }

    if ($CONFIG['driver'] === 'mysql') {
        $m = $CONFIG['mysql'] ?? [];
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $m['host'] ?? 'localhost',
            (int) ($m['port'] ?? 3306),
            $m['db'] ?? '',
            $m['charset'] ?? 'utf8mb4'
        );
        $pdo = new PDO($dsn, $m['user'] ?? '', $m['pass'] ?? '', $options);
        // Keep CURRENT_TIMESTAMP and date comparisons aligned with the clinic.
        // The numeric offset works even when MySQL timezone tables are absent.
        try {
            $pdo->exec("SET time_zone = '+03:30'");
        } catch (PDOException $e) {
            // Some shared hosts deny session timezone changes. Application
            // timestamps are still written explicitly in Tehran time.
            app_log('warning', 'database session timezone could not be set');
        }
        return $pdo;
    }

    throw new RuntimeException('Unsupported database driver: ' . $CONFIG['driver']);
}

/** True when the database answers, regardless of whether tables exist yet. */
function db_ready(): bool
{
    try {
        db()->query('SELECT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function db_driver(): string
{
    try {
        return db()->getAttribute(PDO::ATTR_DRIVER_NAME);
    } catch (Throwable $e) {
        return 'none';
    }
}

function db_table_exists(string $table): bool
{
    try {
        $driver = db_driver();
        if ($driver === 'sqlite') {
            $stmt = db()->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=?");
        } else {
            $stmt = db()->prepare('SHOW TABLES LIKE ?');
        }
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}
