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
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    if (PHP_SAPI === 'cli' || !APP_CONFIGURED || preg_match('#/admin/(?:updates|login)\.php$#', $script)) return;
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
            header('Content-Type: text/html; charset=utf-8');
            $base = preg_replace('#/(?:admin|api)/[^/]+$#', '', $script);
            if ($base === $script) $base = dirname($script);
            $base = htmlspecialchars(rtrim($base, '/.'), ENT_QUOTES, 'UTF-8');
            echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>به‌روزرسانی سایت | کلینیک باقری</title><style>@font-face{font-family:Clinic;src:url("' . $base . '/assets/fonts/Vazirmatn-Regular.woff2") format("woff2");font-display:swap}body{font-family:Clinic,Tahoma,sans-serif!important}
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#edf4f4;color:#26323b;font:16px/2 Tahoma,sans-serif;padding:24px}main{width:min(640px,100%);background:white;border-top:6px solid #458f91;border-radius:24px;padding:clamp(24px,6vw,56px);box-shadow:0 24px 70px #26323b12}.brand{color:#2f6e70;font-size:14px;margin:0 0 36px}.symbol{width:64px;height:64px;border:5px solid #dceaea;border-top-color:#458f91;border-radius:50%;animation:turn 1.8s linear infinite}h1{font-size:clamp(24px,5vw,34px);line-height:1.7;margin:24px 0 12px}p{color:#59636e}nav{display:flex;flex-wrap:wrap;gap:12px;margin-top:28px}a{display:inline-block;padding:10px 18px;border:1px solid #b9cccc;border-radius:10px;color:#245c5e;text-decoration:none}a:first-child{background:#2f6e70;color:white}a:focus-visible{outline:3px solid #26323b;outline-offset:4px}small{display:block;margin-top:32px;color:#59636e}@keyframes turn{to{transform:rotate(360deg)}}@media(prefers-reduced-motion:reduce){.symbol{animation:none}}
</style></head><body><main><p class="brand">کلینیک دندانپزشکی دکتر باقری</p><div class="symbol" aria-hidden="true"></div><h1>در حال به‌روزرسانی سایت هستیم</h1><p>دسترسی به سایت و ثبت نوبت موقتاً متوقف است. لطفاً کمی بعد دوباره وضعیت را بررسی کنید.</p><nav aria-label="دسترسی"><a href="' . $base . '/index.php">بررسی دوبارهٔ سایت</a><a href="' . $base . '/admin/updates.php">ورود مدیر و بررسی آپدیت</a></nav><small>اگر قبلاً درخواست نوبت ثبت کرده‌اید، برای پیگیری منتظر بازگشت سایت بمانید.</small></main></body></html>';
        }
        exit;
    }
    register_shutdown_function(static function () use ($guard): void { flock($guard, LOCK_UN); fclose($guard); });
}
