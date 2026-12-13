<?php
declare(strict_types=1);

function app_update_storage(): string
{
    global $CONFIG;
    return rtrim((string) ($CONFIG['storage_path'] ?? APP_ROOT . '/storage'), '/\\');
}

/** Normal web requests hold a shared lock until shutdown, draining before updates. */
function app_update_request_lock(): void
{
    if (PHP_SAPI === 'cli' || !APP_CONFIGURED || basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'updates.php') return;
    $storage = app_update_storage();
    if (!is_dir($storage)) return; // The updater cannot run without this directory either.
    $guard = @fopen($storage . '/system-update.guard', 'c+b');
    $marker = $storage . '/update-maintenance.json';
    $maintenance = is_file($marker);
    if (!$guard && !$maintenance) return;
    $locked = $guard && @flock($guard, LOCK_SH | LOCK_NB);
    // Recheck after locking: an updater may have stopped between the initial
    // marker check and acquisition of this request's shared lock.
    clearstatcache(true, $marker);
    if (!$locked || is_file($marker)) {
        if (is_resource($guard)) fclose($guard);
        http_response_code(503);
        header('Retry-After: 30');
        header('Cache-Control: no-store');
        if (str_contains((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'سایت در حال به‌روزرسانی است. کمی بعد دوباره تلاش کنید.'], JSON_UNESCAPED_UNICODE);
        } else {
            echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>به‌روزرسانی سایت</title><p>سایت در حال به‌روزرسانی است. کمی بعد دوباره تلاش کنید.</p></html>';
        }
        exit;
    }
    register_shutdown_function(static function () use ($guard): void { flock($guard, LOCK_UN); fclose($guard); });
}
