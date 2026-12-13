<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
require __DIR__ . '/../_core/admin_layout.php';
require __DIR__ . '/../_core/site_content.php';
require_admin();
$defaults = site_content_defaults();
$data = site_content_values();
$error = '';
if (is_post()) {
    admin_require_post();
    try {
        db()->beginTransaction();
        $next = ['texts' => [], 'images' => [], 'hidden' => []];
        foreach (['hero_title', 'hero_description'] as $field) {
            $value = $_POST[$field] ?? '';
            if (!is_string($value)) throw new RuntimeException('متن معتبر نیست.');
            setting_set($field, normalize_text($value, 3000));
        }
        foreach ($defaults['texts'] as $key => $default) {
            $value = $_POST['texts'][$key] ?? $default;
            if (!is_string($value)) throw new RuntimeException('متن معتبر نیست.');
            $value = normalize_text($value, 3000);
            if ($value !== $default) $next['texts'][$key] = $value;
        }
        foreach ($defaults['images'] as $i => $original) {
            $path = $data['images'][$original] ?? $original;
            if (!empty($_POST['reset_image'][$i])) $path = $original;
            if (isset($_FILES['image_' . $i]) && $_FILES['image_' . $i]['error'] !== UPLOAD_ERR_NO_FILE) $path = site_upload_image($_FILES['image_' . $i]);
            if (site_image_allowed($path) && $path !== $original) $next['images'][$original] = $path;
        }
        foreach (['trust', 'about', 'services', 'advanced', 'process', 'gallery', 'brands', 'faq', 'location', 'cta'] as $section) $next['hidden'][$section] = !empty($_POST['hidden'][$section]);
        setting_set('site_content', json_encode($next, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        db()->commit();
        flash_set('success', 'محتوای سایت ذخیره شد.'); redirect('content.php');
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        settings_cache(true);
        $error = $e instanceof RuntimeException ? $e->getMessage() : 'ذخیره انجام نشد.';
        // Preserve all text and visibility choices when an upload fails.
        foreach ($defaults['texts'] as $key => $default) {
            if (is_string($_POST['texts'][$key] ?? null)) $data['texts'][$key] = $_POST['texts'][$key];
        }
        foreach (['trust','about','services','advanced','process','gallery','brands','faq','location','cta'] as $section) $data['hidden'][$section] = !empty($_POST['hidden'][$section]);
    }
}
admin_head('محتوای سایت', 'content.php'); admin_flash();
?>
<div class="page-head"><div><h1>محتوای سایت</h1><p>متن‌ها، تصویر هیرو، معرفی، گالری و نمایش بخش‌ها را تغییر دهید. اطلاعات تماس و ساعت کاری در تنظیمات و عنوان خدمات در بخش خدمات است.</p></div><a class="abtn" href="../" target="_blank" rel="noopener">مشاهده سایت</a></div>
<?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
<nav class="section-nav" aria-label="بخش‌های ویرایش سایت"><a href="#hero-editor">معرفی اصلی</a><a href="#visibility-editor">نمایش بخش‌ها</a><a href="#image-editor">تصاویر</a><a href="#text-editor">جستجو و ویرایش متن</a></nav>
<form method="post" enctype="multipart/form-data" data-track-changes><?= csrf_field() ?>
<div class="card" id="hero-editor"><h2>معرفی اصلی (هیرو)</h2><label class="field"><span>عنوان اصلی (خالی: عنوان پیش‌فرض با نام پزشک)</span><textarea name="hero_title" maxlength="3000"><?= e($error !== '' && is_string($_POST['hero_title'] ?? null) ? $_POST['hero_title'] : setting('hero_title', '')) ?></textarea></label><label class="field"><span>توضیح معرفی (خالی: متن پیش‌فرض)</span><textarea name="hero_description" maxlength="3000"><?= e($error !== '' && is_string($_POST['hero_description'] ?? null) ? $_POST['hero_description'] : setting('hero_description', '')) ?></textarea></label></div>
<div class="card" id="visibility-editor"><h2>نمایش بخش‌ها</h2><p class="hint">فقط بخش‌هایی را علامت بزنید که می‌خواهید از سایت پنهان شوند.</p><div class="grid2"><?php foreach (['trust'=>'ویژگی‌ها', 'about'=>'معرفی', 'services'=>'خدمات', 'advanced'=>'خدمات تکمیلی', 'process'=>'مسیر درمان', 'gallery'=>'گالری', 'brands'=>'برندها', 'faq'=>'پرسش‌های متداول', 'location'=>'موقعیت', 'cta'=>'دعوت به رزرو'] as $section=>$label): ?><label class="checkline"><input type="checkbox" name="hidden[<?= e($section) ?>]" value="1" <?= !empty($data['hidden'][$section]) ? 'checked' : '' ?>> مخفی‌کردن <?= e($label) ?></label><?php endforeach; ?></div></div>
<div class="card" id="image-editor"><h2>تصاویر سایت</h2><p class="hint">JPG، PNG یا WebP؛ هر تصویر حداکثر ۵ مگابایت. فقط تصاویر دارای مجوز و رضایت بیمار را منتشر کنید.</p><div class="grid3">
<?php foreach ($defaults['images'] as $i=>$original): $path = $data['images'][$original] ?? $original; ?>
<div><img class="content-preview" loading="lazy" src="../<?= e($path) ?>" alt="<?= e(str_contains($original, 'hero') ? 'تصویر هیرو' : 'تصویر سایت ' . fa_digits($i + 1)) ?>"><label class="field"><span><?= str_contains($original, 'hero') ? 'تصویر معرفی اصلی' : 'تصویر سایت ' . e(fa_digits($i + 1)) ?></span><input type="file" name="image_<?= $i ?>" accept="image/jpeg,image/png,image/webp"></label><label class="checkline"><input type="checkbox" name="reset_image[<?= $i ?>]" value="1"> بازگشت به تصویر پیش‌فرض</label></div>
<?php endforeach; ?></div></div>
<div class="card" id="text-editor"><h2>متن‌های صفحه به ترتیب نمایش</h2><p class="hint">متن فعلی یا بخشی از عبارت را جستجو کنید. متن خالی، آن عبارت را حذف می‌کند.</p><label class="field editor-search"><span>پیدا کردن متن در سایت</span><input type="search" data-content-search placeholder="مثلاً پرسش‌های متداول"><span data-search-count role="status"></span></label>
<?php foreach ($defaults['texts'] as $key=>$default): ?><label class="field editor-field"><span><?= e(mb_substr($default, 0, 100)) ?></span><textarea name="texts[<?= e($key) ?>]" rows="<?= mb_strlen($default) > 110 ? 3 : 1 ?>" maxlength="3000"><?= e($data['texts'][$key] ?? $default) ?></textarea></label><?php endforeach; ?></div>
<div class="save-bar"><p data-save-status>پس از ذخیره، نتیجه را در سایت ببینید.</p><button class="abtn primary" type="submit">ذخیره محتوای سایت</button></div></form>
<?php admin_foot(); ?>
