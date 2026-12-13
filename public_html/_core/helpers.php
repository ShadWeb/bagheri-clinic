<?php
declare(strict_types=1);

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Convert Latin digits to Persian digits. */
function fa_digits($value): string
{
    return strtr((string) $value, [
        '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
    ]);
}

/** Convert Persian/Arabic digits to Latin digits. */
function en_digits($value): string
{
    return strtr((string) $value, [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '٫' => '.', '،' => ',',
    ]);
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function app_log(string $level, string $message, array $context = []): void
{
    global $CONFIG;
    $path = $CONFIG['log_path'] ?? (APP_ROOT . '/storage/logs/app.log');
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $line = json_encode([
        'ts'      => date('c'),
        'ts_fa'   => function_exists('fa_datetime') ? fa_datetime(date('Y-m-d H:i:s')) : '',
        'level'   => $level,
        'message' => $message,
        'context' => $context,
        'ip_hash' => hash_hmac('sha256', client_ip(), (string) ($CONFIG['app_secret'] ?? 'bagheri')),
        'uri'     => $_SERVER['REQUEST_URI'] ?? '',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    foreach (['ai_api_key', 'ai_proxy_secret', 'app_secret'] as $secretKey) {
        $secret = (string) ($CONFIG[$secretKey] ?? '');
        if ($secret !== '') $line = str_replace($secret, '[REDACTED]', (string) $line);
    }
    @file_put_contents($path, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_ok($token): bool
{
    return is_string($token)
        && !empty($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/**
 * File-based sliding-window rate limiter (works without extra DB tables).
 * A stable lock protects reads and atomic replacement of the bucket file.
 * Security callers fail closed if state cannot be read or persisted.
 */
function rate_limit_ok(string $bucket, int $max, int $window, bool $consume = true, bool $failClosed = true): bool
{
    global $CONFIG;
    $dir = ($CONFIG['storage_path'] ?? (APP_ROOT . '/storage')) . '/ratelimit';
    $file = $dir . '/' . hash('sha256', $bucket) . '.json';
    $guard = null;
    $output = null;
    $temporary = null;
    $newBucket = false;
    $persisted = false;
    try {
        if ($max < 1 || $window < 1) {
            throw new RuntimeException('Invalid rate limiter configuration.');
        }
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Rate limiter directory unavailable.');
        }
        // Never lock the data inode: it is replaced after a complete write.
        $guard = @fopen($file . '.lock', 'c+b');
        if (!$guard || !@flock($guard, LOCK_EX)) {
            throw new RuntimeException('Rate limiter lock unavailable.');
        }
        $hits = [];
        // A failed stat is ambiguous: it must never mean an empty counter.
        // Exclusive creation proves absence without truncating existing state.
        $output = @fopen($file, 'x+b');
        if ($output) {
            $newBucket = true;
            $closed = @fclose($output);
            $output = null;
            if (!$closed) {
                throw new RuntimeException('Rate limiter initialization failed.');
            }
        } else {
            $raw = @file_get_contents($file);
            if ($raw === false) {
                throw new RuntimeException('Rate limiter read failed.');
            }
            $hits = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
            if (!is_array($hits) || !array_is_list($hits)) {
                throw new RuntimeException('Invalid rate limiter state.');
            }
            foreach ($hits as $hit) {
                if (!is_int($hit) || $hit < 0) {
                    throw new RuntimeException('Invalid rate limiter timestamp.');
                }
            }
        }
        $now = time();
        $hits = array_values(array_filter($hits, static fn(int $t) => $t > $now - $window));
        if (count($hits) >= $max) {
            return false;
        }
        if ($consume) {
            $hits[] = $now;
        }
        $encoded = json_encode($hits, JSON_THROW_ON_ERROR);
        $temporary = $file . '.' . bin2hex(random_bytes(8)) . '.tmp';
        $output = @fopen($temporary, 'x+b');
        if (!$output) {
            throw new RuntimeException('Rate limiter write unavailable.');
        }
        $offset = 0;
        while ($offset < strlen($encoded)) {
            $written = @fwrite($output, substr($encoded, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Rate limiter write failed.');
            }
            $offset += $written;
        }
        if (!@fflush($output)) {
            throw new RuntimeException('Rate limiter flush failed.');
        }
        $closed = @fclose($output);
        $output = null;
        if (!$closed || !@rename($temporary, $file)) {
            throw new RuntimeException('Rate limiter replacement failed.');
        }
        $temporary = null;
        $persisted = true;
        return true;
    } catch (Throwable $e) {
        app_log('warning', 'rate limiter unavailable', ['bucket_hash' => hash('sha256', $bucket), 'type' => get_class($e)]);
        return !$failClosed;
    } finally {
        if (is_resource($output)) {
            @fclose($output);
        }
        if ($temporary !== null) {
            @unlink($temporary);
        }
        if ($newBucket && !$persisted) {
            // Remove only our uncommitted placeholder, under the same lock.
            @unlink($file);
        }
        if (is_resource($guard)) {
            @flock($guard, LOCK_UN);
            @fclose($guard);
        }
    }
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function normalize_phone(string $phone): string
{
    $phone = en_digits(trim($phone));
    $phone = preg_replace('/[\s\-()\.]+/', '', $phone) ?? '';
    if (str_starts_with($phone, '+98')) {
        $phone = '0' . substr($phone, 3);
    } elseif (str_starts_with($phone, '0098')) {
        $phone = '0' . substr($phone, 4);
    } elseif (str_starts_with($phone, '98') && strlen($phone) === 12) {
        $phone = '0' . substr($phone, 2);
    }
    return $phone;
}

function is_valid_mobile(string $phone): bool
{
    return (bool) preg_match('/^09\d{9}$/', $phone);
}

function normalize_text(string $value, int $max = 500): string
{
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    $value = preg_replace('/\s+/u', ' ', $value) ?? '';
    $value = trim($value);
    if (mb_strlen($value, 'UTF-8') > $max) {
        $value = mb_substr($value, 0, $max, 'UTF-8');
    }
    return $value;
}

function base_url(string $path = ''): string
{
    global $CONFIG;
    $base = rtrim((string) ($CONFIG['base_url'] ?? ''), '/');
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base = $scheme . '://' . $host;
    }
    return $path === '' ? $base : $base . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 302);
    exit;
}

function request_json(): array
{
    $ctype = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ctype, 'application/json') !== false) {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384) {
            json_out(['ok' => false, 'error' => 'دادهٔ ارسالی بیش از اندازه بزرگ است.'], 413);
        }
        $raw = file_get_contents('php://input') ?: '';
        if (!mb_check_encoding($raw, 'UTF-8')) {
            json_out(['ok' => false, 'error' => 'دادهٔ ارسالی باید UTF-8 باشد.'], 400);
        }
        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            json_out(['ok' => false, 'error' => 'بدنهٔ JSON معتبر نیست.'], 400);
        }
        return is_array($data) && !array_is_list($data) ? $data : [];
    }
    return $_POST;
}

function query_int(string $key, int $default = 0): int
{
    $value = $_GET[$key] ?? null;
    return is_numeric($value) ? (int) $value : $default;
}
