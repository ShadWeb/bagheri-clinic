<?php
declare(strict_types=1);

function clinic_data(bool $refresh = false): array
{
    static $data = null;
    if ($data === null || $refresh) {
        $file = APP_ROOT . '/content/clinic.json';
        $raw = is_file($file) ? file_get_contents($file) : '';
        $decoded = json_decode((string) $raw, true);
        $data = is_array($decoded) ? $decoded : [];
    }
    return $data;
}

function clinic_value(string $key, $default = null)
{
    $data = clinic_data();
    return array_key_exists($key, $data) ? $data[$key] : $default;
}

/** All settings rows, cached for the request. */
function settings_cache(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }
    $cache = [];
    try {
        $rows = db()->query('SELECT skey, svalue FROM settings')->fetchAll();
        foreach ($rows as $row) {
            $cache[$row['skey']] = $row['svalue'];
        }
    } catch (Throwable $e) {
        // Not installed yet: fall back to content/clinic.json.
    }
    return $cache;
}

function setting(string $key, $default = null)
{
    $cache = settings_cache();
    if (array_key_exists($key, $cache) && $cache[$key] !== null && $cache[$key] !== '') {
        return $cache[$key];
    }
    $fallback = clinic_value($key, $default);
    return ($fallback === null || $fallback === '') ? $default : $fallback;
}

function setting_bool(string $key, bool $default = false): bool
{
    $value = setting($key, $default ? '1' : '0');
    return in_array((string) $value, ['1', 'true', 'on', 'yes'], true);
}

function setting_set(string $key, string $value): void
{
    $pdo = db();
    $stmt = $pdo->prepare('UPDATE settings SET svalue = ? WHERE skey = ?');
    $stmt->execute([$value, $key]);
    if ($stmt->rowCount() === 0) {
        try {
            $ins = $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)');
            $ins->execute([$key, $value]);
        } catch (PDOException $e) {
            // Row existed but value was unchanged, or a concurrent insert won.
            $stmt->execute([$value, $key]);
        }
    }
    settings_cache(true);
}

function weekly_hours_array(): array
{
    $raw = setting('weekly_hours', '');
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($decoded)) {
        $decoded = clinic_value('weekly_hours', []);
    }
    return is_array($decoded) ? $decoded : [];
}

function clinic_services(): array
{
    $services = clinic_value('services', []);
    return is_array($services) ? $services : [];
}
