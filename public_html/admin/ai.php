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
        $baseUrl = trim(is_string($_POST['base_url'] ?? null) ? $_POST['base_url'] : '');
        $apiKey = trim(is_string($_POST['api_key'] ?? null) ? $_POST['api_key'] : '');
        $model = normalize_text(is_string($_POST['model'] ?? null) ? $_POST['model'] : '', 100);
        if ($baseUrl !== '' && (!filter_var($baseUrl, FILTER_VALIDATE_URL) || !str_starts_with($baseUrl, 'https://') || parse_url($baseUrl, PHP_URL_USER) || parse_url($baseUrl, PHP_URL_QUERY) || parse_url($baseUrl, PHP_URL_FRAGMENT))) {
            $result = 'نشانی پایه باید یک URL معتبر HTTPS بدون نام کاربری و پارامتر باشد.';
        } elseif (strlen($apiKey) > 2048 || preg_match('/[\r\n\x00]/', $apiKey)) {
            $result = 'کلید معتبر نیست.';
        } elseif ($model !== '' && !preg_match('/^[\pL\pN_.:\/\-]+$/u', $model)) {
            $result = 'نام مدل معتبر نیست.';
        } else {
            if ($apiKey !== '') {
                try { ai_save_panel_key($apiKey); }
                catch (Throwable $e) { flash_set('error', 'ذخیرهٔ کلید انجام نشد؛ app_secret و OpenSSL را بررسی کنید.'); redirect('ai.php'); }
            }
            if (!empty($_POST['clear_key'])) setting_set('ai_key_encrypted', '');
            setting_set('ai_base_url', rtrim($baseUrl, '/'));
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
<div class="flash info">این اتصال برای دستیار بیماران و دستیار اپراتور در میز کار استفاده می‌شود. سهمیهٔ روزانه بین هر دو مشترک است. دستیار اپراتور راهنما پیشنهاد می‌کند؛ ثبت و تغییر نوبت از فرم مربوط و با تأیید شما انجام می‌شود.</div>
<?php if ($result): ?><div role="status" class="flash <?= $success ? 'success' : 'error' ?>"><?= e($result) ?></div><?php endif; ?>
<div class="card"><h2>وضعیت اتصال</h2><p><?= ai_is_configured() ? 'دستیار پیکربندی شده است.' : 'دستیار فعال یا پیکربندی نشده است؛ فرم رزرو معمولی در دسترس است.' ?></p><p class="hint">اتصال GapGPT و سایر سرویس‌های سازگار با OpenAI پشتیبانی می‌شود. کلید ذخیره‌شده در فرم نمایش داده نمی‌شود.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="test"><button class="abtn" type="submit">آزمایش اتصال دستیار</button></form></div>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<label class="checkline"><input type="checkbox" name="enabled" value="1" <?= ai_config()['enabled'] ? 'checked' : '' ?>> فعال‌سازی دستیار هوش مصنوعی</label>
<label class="field"><span>نشانی پایهٔ API</span><input type="url" name="base_url" dir="ltr" maxlength="500" placeholder="https://api.gapgpt.ir/v1" value="<?= e(ai_config()['base_url']) ?>"><span class="hint">GapGPT: https://api.gapgpt.ir/v1 — مسیر chat/completions خودکار اضافه می‌شود.</span></label>
<label class="field"><span>API Key جدید</span><input type="password" name="api_key" dir="ltr" maxlength="2048" autocomplete="new-password" placeholder="<?= ai_config()['api_key'] !== '' ? 'کلید موجود است؛ برای حفظ آن خالی بگذارید' : 'کلید سرویس را وارد کنید' ?>"><span class="hint">کلید با app_secret رمزگذاری و در دیتابیس نگهداری می‌شود. نام دقیق مدل را از حساب ارائه‌دهنده وارد کنید.</span></label>
<label class="checkline"><input type="checkbox" name="clear_key" value="1"> حذف کلید ذخیره‌شده در پنل (بازگشت به تنظیمات فایل خصوصی)</label>
<label class="field"><span>نام مدل</span><input name="model" maxlength="100" value="<?= e(setting('ai_model', $CONFIG['ai_model'] ?? '')) ?>"></label>
<div class="grid2"><label class="field"><span>حداکثر درخواست روزانه</span><input type="number" name="daily_limit" min="1" max="<?= (int) ($CONFIG['ai_daily_limit'] ?? 100) ?>" value="<?= ai_daily_limit() ?>"><span class="hint">اصلاح پاسخ و بررسی ساعت هم از سهمیه کم می‌شود.</span></label>
<label class="field"><span>نگهداری گزارش (روز)</span><input type="number" name="retention" min="1" max="365" value="<?= (int) setting('ai_retention_days',30) ?>"></label></div>
<label class="field"><span>راهنمای تکمیلی پاسخ‌گویی</span><textarea name="instructions" rows="5" maxlength="3000"><?= e(setting('ai_extra_instructions','')) ?></textarea></label>
<label class="checkline"><input type="checkbox" name="store_text" value="1" <?= setting_bool('ai_store_chat_text') ? 'checked' : '' ?>> ذخیره متن پیام (پیش‌فرض خاموش)</label>
<p class="hint">با خاموش‌کردن این گزینه متن‌های قبلی حذف می‌شوند؛ فقط شمارنده، نتیجه و شناسهٔ ناشناس برای کنترل مصرف می‌ماند.</p>
<button class="abtn primary" type="submit">ذخیره تنظیمات دستیار</button></form>
<?php admin_foot(); ?>
