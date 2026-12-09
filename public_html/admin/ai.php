<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
require_once APP_ROOT . '/lib/ai.php';
require __DIR__ . '/../_core/admin_layout.php';
require_admin();
chat_schema_ready();
$result = '';
$success = false;
if (is_post()) {
    admin_require_post();
    if (($_POST['action'] ?? '') === 'test') {
        if (!rate_limit_ok('ai-test|' . (string) (admin_user()['id'] ?? 0), 3, 60, true, true)) {
            $result = 'کمی بعد دوباره اتصال را بررسی کنید.';
        } else {
            $test = ai_request([['role'=>'user','content'=>'فقط بنویس: آماده']], 16);
            $success = $test['ok'];
            $result = $success ? 'اتصال برقرار است و مدل پاسخ داد.' : ($test['error'] ?? 'اتصال برقرار نشد.');
            ai_usage_log((int) ($test['tokens'] ?? 0), $success ? 'connection_ok' : 'connection_failed', '');
        }
    } else {
        $model = normalize_text(is_string($_POST['model'] ?? null) ? $_POST['model'] : '', 100);
        if ($model !== '' && !preg_match('/^[\pL\pN_.:\/\-]+$/u', $model)) {
            $result = 'نام مدل معتبر نیست.';
        } else {
            setting_set('ai_enabled', !empty($_POST['enabled']) ? '1' : '0');
            setting_set('ai_model', $model);
            setting_set('ai_daily_limit', (string) max(1, min((int) ($CONFIG['ai_daily_limit'] ?? 100), (int) ($_POST['daily_limit'] ?? 100))));
            setting_set('ai_extra_instructions', normalize_text(is_string($_POST['instructions'] ?? null) ? $_POST['instructions'] : '', 3000));
            setting_set('ai_store_chat_text', !empty($_POST['store_text']) ? '1' : '0');
            setting_set('ai_retention_days', (string) max(1, min(365, (int) ($_POST['retention'] ?? 30))));
            if (empty($_POST['store_text'])) db()->exec('UPDATE ai_usage SET message_text = NULL WHERE message_text IS NOT NULL');
            $result = 'تنظیمات دستیار ذخیره شد.'; $success = true;
        }
    }
}
$usage = ['requests'=>0,'tokens'=>0];
try {
    $stmt = db()->prepare('SELECT COUNT(*) AS requests, COALESCE(SUM(token_usage),0) AS tokens FROM ai_usage WHERE created_at >= ?');
    $stmt->execute([date('Y-m-d') . ' 00:00:00']); $usage = $stmt->fetch();
} catch (Throwable $e) { }
admin_head('دستیار کلینیک', 'ai.php');
?>
<div class="page-head"><div><h1>دستیار کلینیک</h1><p><?= e(fa_date(date('Y-m-d'), true)) ?> · <?= e(fa_digits($usage['requests'])) ?> گفت‌وگو / <?= e(fa_digits($usage['tokens'])) ?> توکن امروز</p></div></div>
<?php if ($result): ?><div role="status" class="flash <?= $success ? 'success' : 'error' ?>"><?= e($result) ?></div><?php endif; ?>
<div class="card"><h2>وضعیت اتصال</h2><p><?= ai_is_configured() ? 'دستیار پیکربندی شده است.' : 'دستیار فعال یا پیکربندی نشده است؛ فرم رزرو معمولی در دسترس است.' ?></p><p class="hint">کلید و نشانی اتصال فقط در فایل خصوصی config.php نگهداری می‌شوند.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="test"><button class="abtn" type="submit">آزمایش اتصال دستیار</button></form></div>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<label class="checkline"><input type="checkbox" name="enabled" value="1" <?= setting_bool('ai_enabled', true) ? 'checked' : '' ?>> نمایش دستیار (پس از فعال‌سازی اتصال در فایل خصوصی)</label>
<label class="field"><span>نام مدل</span><input name="model" maxlength="100" value="<?= e(setting('ai_model', $CONFIG['ai_model'] ?? '')) ?>"></label>
<div class="grid2"><label class="field"><span>حداکثر درخواست روزانه</span><input type="number" name="daily_limit" min="1" max="<?= (int) ($CONFIG['ai_daily_limit'] ?? 100) ?>" value="<?= ai_daily_limit() ?>"><span class="hint">اصلاح پاسخ و بررسی ساعت هم از سهمیه کم می‌شود.</span></label>
<label class="field"><span>نگهداری گزارش (روز)</span><input type="number" name="retention" min="1" max="365" value="<?= (int) setting('ai_retention_days',30) ?>"></label></div>
<label class="field"><span>راهنمای تکمیلی پاسخ‌گویی</span><textarea name="instructions" rows="5" maxlength="3000"><?= e(setting('ai_extra_instructions','')) ?></textarea></label>
<label class="checkline"><input type="checkbox" name="store_text" value="1" <?= setting_bool('ai_store_chat_text') ? 'checked' : '' ?>> ذخیره متن پیام (پیش‌فرض خاموش)</label>
<p class="hint">با خاموش‌کردن این گزینه متن‌های قبلی حذف می‌شوند؛ فقط شمارنده، نتیجه و شناسهٔ ناشناس برای کنترل مصرف می‌ماند.</p>
<button class="abtn primary" type="submit">ذخیره تنظیمات دستیار</button></form>
<?php admin_foot(); ?>
