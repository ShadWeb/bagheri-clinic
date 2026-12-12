<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/public_html/_core/helpers.php';

// This wrapper injects filesystem failures without relying on platform ACLs
// or adding test hooks to the application. All counters live in memory.
final class RateLimitFaultStream
{
    public $context;
    public static array $files = [];
    public static array $directories = [];
    public static string $fault = '';
    public static int $writes = 0;
    private string $path = '';
    private int $position = 0;

    public function url_stat(string $path, int $flags): array|false
    {
        if (isset(self::$directories[$path])) return ['mode' => 0040777, 2 => 0040777, 'size' => 0, 7 => 0];
        if (array_key_exists($path, self::$files)) {
            $size = strlen(self::$files[$path]);
            return ['mode' => 0100666, 2 => 0100666, 'size' => $size, 7 => $size];
        }
        return false;
    }

    public function mkdir(string $path, int $mode, int $options): bool
    {
        if (self::$fault === 'mkdir') return false;
        self::$directories[$path] = true;
        return true;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        if ((str_ends_with($path, '.lock') && self::$fault === 'open')
            || ($mode[0] === 'r' && self::$fault === 'read')
            || ($mode[0] === 'x' && self::$fault === 'temporary')) return false;
        if ($mode[0] === 'r' && !isset(self::$files[$path])) return false;
        if ($mode[0] === 'x' && isset(self::$files[$path])) return false;
        self::$files[$path] ??= '';
        $this->path = $path;
        return true;
    }

    public function stream_stat(): array|false { return $this->url_stat($this->path, 0); }
    public function stream_lock(int $operation): bool { return $operation === LOCK_UN || self::$fault !== 'lock'; }
    public function stream_eof(): bool { return $this->position >= strlen(self::$files[$this->path]); }
    public function stream_read(int $count): string
    {
        $value = substr(self::$files[$this->path], $this->position, $count);
        $this->position += strlen($value);
        return $value;
    }

    public function stream_write(string $value): int
    {
        self::$writes++;
        if (self::$fault === 'write' || (self::$fault === 'partial' && self::$writes > 1)) return 0;
        if (in_array(self::$fault, ['partial', 'short'], true)) $value = substr($value, 0, 2);
        $length = strlen($value);
        self::$files[$this->path] = substr_replace(self::$files[$this->path], $value, $this->position, $length);
        $this->position += $length;
        return $length;
    }

    public function stream_flush(): bool { return self::$fault !== 'flush'; }
    public function rename(string $from, string $to): bool
    {
        if (self::$fault === 'rename') return false;
        self::$files[$to] = self::$files[$from];
        unset(self::$files[$from]);
        return true;
    }
    public function unlink(string $path): bool { unset(self::$files[$path]); return true; }
}

stream_wrapper_register('ratetest', RateLimitFaultStream::class);
$run = APP_ROOT . '/storage/phase1-rate-' . bin2hex(random_bytes(8));
mkdir($run, 0775, true);
$CONFIG = ['storage_path' => 'ratetest://storage', 'log_path' => $run . '/app.log', 'app_secret' => 'fixture-only'];
$checks = 0;
function check_rate(string $name, bool $condition): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL rate limiter: ' . $name);
    $checks++;
    echo 'PASS: ' . $name . PHP_EOL;
}
function reset_rate_stream(string $fault = '', ?string $state = null): string
{
    RateLimitFaultStream::$files = [];
    RateLimitFaultStream::$directories = ['ratetest://storage' => true];
    RateLimitFaultStream::$fault = $fault;
    RateLimitFaultStream::$writes = 0;
    $file = 'ratetest://storage/ratelimit/' . hash('sha256', 'regression') . '.json';
    if ($state !== null) RateLimitFaultStream::$files[$file] = $state;
    clearstatcache();
    return $file;
}

try {
    $file = reset_rate_stream();
    check_rate('non-consuming probe persists an empty bucket', rate_limit_ok('regression', 2, 60, false) && RateLimitFaultStream::$files[$file] === '[]');
    check_rate('first hit allowed', rate_limit_ok('regression', 2, 60));
    check_rate('second hit allowed', rate_limit_ok('regression', 2, 60));
    check_rate('exhausted bucket denied', !rate_limit_ok('regression', 2, 60));
    check_rate('probe does not reset an exhausted bucket', !rate_limit_ok('regression', 2, 60, false) && count(json_decode(RateLimitFaultStream::$files[$file], true)) === 2);
    reset_rate_stream('', json_encode([time() - 61]));
    check_rate('expired hits are pruned', rate_limit_ok('regression', 1, 60));
    foreach (['mkdir', 'open', 'lock', 'read', 'temporary', 'write', 'partial', 'flush', 'rename'] as $fault) {
        $original = json_encode([time()]);
        $file = reset_rate_stream($fault, $original);
        check_rate($fault . ' failure denies the request by default', !rate_limit_ok('regression', 5, 60));
        check_rate($fault . ' failure preserves existing hits and removes temporary data', RateLimitFaultStream::$files[$file] === $original && !array_filter(array_keys(RateLimitFaultStream::$files), static fn($path) => str_ends_with($path, '.tmp')));
        RateLimitFaultStream::$fault = '';
        check_rate($fault . ' failure releases resources for recovery', rate_limit_ok('regression', 5, 60));
    }
    foreach (['', '{broken', '{}', 'null', '["123"]', '[-1]', '[true]'] as $invalid) {
        $file = reset_rate_stream('', $invalid);
        check_rate('corrupt state is denied without resetting it: ' . var_export($invalid, true), !rate_limit_ok('regression', 5, 60) && RateLimitFaultStream::$files[$file] === $invalid);
    }
    reset_rate_stream('short');
    check_rate('positive short writes are completed before allowing a hit', rate_limit_ok('regression', 1, 60) && !rate_limit_ok('regression', 1, 60));
    reset_rate_stream('flush');
    check_rate('read-only probe denies unpersistable state', !rate_limit_ok('regression', 5, 60, false, true));
    reset_rate_stream();
    check_rate('invalid limits cannot silently disable enforcement', !rate_limit_ok('regression', 0, 60) && !rate_limit_ok('regression', 5, 0));
    echo "PASS: $checks rate-limiter regressions; artifacts: $run\n";
} finally {
    stream_wrapper_unregister('ratetest');
}
