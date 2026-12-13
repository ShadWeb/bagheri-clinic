<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
require __DIR__ . '/../_core/admin_layout.php';
require_once APP_ROOT . '/lib/update.php';
// Existing authenticated admins can recover even if interrupted MySQL DDL
// temporarily removed the live admins table. The private backup is verified.
if (!update_recovery_admin()) require_admin();

$isAction = is_post() || isset($_GET['action']);
try {
    update_recover();
    if (($_GET['action'] ?? '') === 'diagnostics') {
        $diagnosticJob = update_job(is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
        $diagnostics = update_job_dir($diagnosticJob['id']) . '/diagnostics.jsonl';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="update-' . $diagnosticJob['id'] . '.json"');
        header('Cache-Control: no-store');
        $events = [];
        if (is_file($diagnostics)) {
            foreach (file($diagnostics, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $event = json_decode($line, true); if (is_array($event)) $events[] = $event;
            }
        }
        echo json_encode(['job' => update_public_job($diagnosticJob), 'events' => $events], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        exit;
    }
    if (($_GET['action'] ?? '') === 'status') {
        json_out(['ok' => true, 'job' => update_public_job(update_job(is_string($_GET['id'] ?? null) ? $_GET['id'] : ''))]);
    }
    if (is_post()) {
        if (!csrf_ok($_POST['csrf'] ?? '')) json_out(['ok' => false, 'error' => 'نشست منقضی شده است. صفحه را تازه کنید.'], 419);
        $action = $_POST['action'] ?? '';
        if ($action === 'upload') {
            $upload = $_FILES['package'] ?? null;
            if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
                json_out(['ok' => false, 'error' => 'فایل ZIP دریافت نشد. محدودیت حجم آپلود هاست را بررسی کنید.'], 422);
            }
            if (!is_int($upload['size']) || $upload['size'] > 64 * 1024 * 1024) json_out(['ok' => false, 'error' => 'حداکثر حجم بسته ۶۴ مگابایت است.'], 413);
            $incoming = app_update_storage() . '/updates/incoming';
            if (!is_dir($incoming) && !mkdir($incoming, 0700, true)) throw new RuntimeException('Private upload directory is not writable.');
            $path = $incoming . '/' . bin2hex(random_bytes(16)) . '.zip';
            if (!move_uploaded_file($upload['tmp_name'], $path)) throw new RuntimeException('Could not save upload.');
            try { $job = update_stage($path, (int) admin_user()['id']); }
            finally { @unlink($path); }
            json_out(['ok' => true, 'job' => update_public_job($job)]);
        }
        if ($action === 'apply') {
            $id = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
            // Release the session so authenticated status requests can read progress.
            session_write_close();
            ignore_user_abort(true);
            if (function_exists('set_time_limit')) @set_time_limit(120);
            $job = update_apply($id);
            json_out(['ok' => true, 'job' => update_public_job($job)]);
        }
        json_out(['ok' => false, 'error' => 'درخواست معتبر نیست.'], 422);
    }
} catch (Throwable $e) {
    app_log('warning', 'update request rejected', ['type' => get_class($e)]);
    if ($isAction) json_out(['ok' => false, 'error' => $e->getMessage()], 422);
    $pageError = 'بازیابی به‌روزرسانی کامل نشد. پشتیبان خصوصی و مجوز فایل‌ها را بررسی کنید.';
}

$jobs = [];
foreach (glob(app_update_storage() . '/updates/*/job.json') ?: [] as $file) {
    try { $jobs[] = update_public_job(update_job(basename(dirname($file)))); } catch (Throwable $ignored) { }
}
usort($jobs, static fn(array $a, array $b) => strcmp($b['created_at'], $a['created_at']));
admin_head('به‌روزرسانی سیستم', 'updates.php');
?>
<div class="page-head"><div><h1>به‌روزرسانی سیستم</h1><p>نسخهٔ فعلی: <b id="system-version" dir="ltr"><?= e(APP_VERSION) ?></b> · بستهٔ رسمی و امضاشده را بارگذاری کنید.</p></div></div>
<?php if (isset($pageError)): ?><div class="flash error"><?= e($pageError) ?></div><?php endif; ?>
<div class="card">
  <h2>بارگذاری نسخهٔ جدید</h2>
  <p>پیش از اعمال، امضا، نسخه و همهٔ فایل‌ها بررسی می‌شوند. سپس پشتیبان کامل فایل‌ها و پایگاه داده در storage خصوصی ذخیره می‌شود. تنظیمات، تصاویر و داده‌های بیماران حفظ می‌شوند.</p>
  <p class="hint">هنگام اعمال، رزرو و سایر درخواست‌ها موقتاً متوقف می‌شوند. بسته‌های قدیمی، بدون امضا یا با مسیرهای ناامن پذیرفته نمی‌شوند. محدودیت آپلود هاست: <?= e(ini_get('upload_max_filesize')) ?>؛ POST: <?= e(ini_get('post_max_size')) ?>.</p>
  <form id="update-upload" method="post" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="upload">
    <label class="field"><span>فایل نسخه (ZIP)</span><input type="file" name="package" accept=".zip,application/zip" required></label>
    <button class="abtn primary" type="submit" id="update-validate">بارگذاری و بررسی بسته</button>
  </form>
  <div id="update-feedback" class="flash info" role="status" aria-live="polite" hidden></div>
  <div id="update-preview" hidden><p id="update-version-summary"></p><button class="abtn primary" type="button" id="update-apply">تهیه پشتیبان و اعمال به‌روزرسانی</button></div>
  <div id="update-status" class="update-console" hidden>
    <div class="update-console-head"><h2>وضعیت نصب</h2><span id="update-elapsed"></span></div>
    <label for="update-progress">پیشرفت مراحل نصب</label><progress id="update-progress" max="100" value="0"></progress>
    <p id="update-state" role="status" aria-live="polite"></p><p id="update-detail" class="hint"></p>
    <ol id="update-steps" class="update-steps"><li data-step="backing_up">پشتیبان‌گیری</li><li data-step="applying">نصب فایل‌ها</li><li data-step="migrating">پایگاه داده</li><li data-step="verifying">بررسی نهایی</li></ol>
    <div class="actions"><button type="button" class="abtn" id="update-refresh">بررسی وضعیت و بازیابی</button><a class="abtn" id="update-report" href="#">دانلود گزارش تشخیصی</a></div>
    <p class="hint">درصد نشان‌دهندهٔ مراحل انجام‌شده است؛ زمان باقی‌مانده تخمینی نیست. اگر ارتباط قطع شود، از دکمهٔ بررسی وضعیت استفاده کنید.</p>
    <details><summary>گزارش مراحل</summary><ol id="update-logs"></ol></details>
  </div>
</div>
<div class="card"><h2>سوابق و پشتیبان‌ها</h2>
<?php if (!$jobs): ?><p class="empty">هنوز بسته‌ای بارگذاری نشده است.</p><?php endif; ?>
<?php foreach (array_slice($jobs, 0, 15) as $job): ?><details><summary><?= e($job['created_at']) ?> · <?= e($job['version']) ?> · <?= e($job['state']) ?></summary><p class="hint">شناسهٔ پشتیبان خصوصی: <span dir="ltr"><?= e($job['id']) ?></span></p><?php if (!empty($job['error'])): ?><p class="flash error"><?= e($job['error']) ?></p><?php endif; ?><a class="abtn sm" href="?action=diagnostics&amp;id=<?= e($job['id']) ?>">دانلود گزارش تشخیصی</a><ul><?php foreach ($job['logs'] as $log): ?><li><?= e($log['message']) ?></li><?php endforeach; ?></ul></details><?php endforeach; ?>
</div>
<script type="application/json" id="update-initial"><?= json_encode($jobs[0] ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script src="../assets/js/updates.js?v=<?= e(APP_VERSION) ?>" defer></script>
<?php admin_foot(); ?>
