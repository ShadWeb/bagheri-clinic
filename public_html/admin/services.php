<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
require __DIR__ . '/../_core/admin_layout.php';
require_admin();
require __DIR__ . '/../_core/site_content.php';

$errors = [];
$old = [];

if (is_post()) {
    admin_require_post();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $title = normalize_text((string) ($_POST['title'] ?? ''), 120);
        $duration = (int) ($_POST['duration_min'] ?? 30);
        $sort = (int) ($_POST['sort'] ?? 0);
        $isActive = !empty($_POST['is_active']);

        if (mb_strlen($title, 'UTF-8') < 2) {
            $errors['title'] = 'عنوان خدمت را وارد کنید.';
        }
        if ($duration < 10 || $duration > 240) {
            $errors['duration_min'] = 'مدت خدمت باید بین ۱۰ تا ۲۴۰ دقیقه باشد.';
        }
        if ($sort < 0 || $sort > 999) {
            $sort = 0;
        }

        if (!$errors) {
            try {
                $image = isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE ? site_upload_image($_FILES['image']) : null;
                db()->beginTransaction();
                if ($id > 0) {
                    $stmt = db()->prepare('UPDATE services SET title = ?, duration_min = ?, is_active = ?, sort = ? WHERE id = ?');
                    $stmt->execute([$title, $duration, $isActive ? 1 : 0, $sort, $id]);
                    flash_set('success', 'خدمت به‌روزرسانی شد.');
                } else {
                    $stmt = db()->prepare('INSERT INTO services (title, duration_min, is_active, sort) VALUES (?, ?, ?, ?)');
                    $stmt->execute([$title, $duration, $isActive ? 1 : 0, $sort]);
                    $id = (int) db()->lastInsertId();
                    flash_set('success', 'خدمت جدید اضافه شد.');
                }
                setting_set('service_description_' . $id, normalize_text((string) ($_POST['description'] ?? ''), 1500));
                if ($image !== null) setting_set('service_image_' . $id, $image);
                db()->commit();
                redirect('services.php');
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                settings_cache(true);
                flash_get();
                app_log('error', 'service save failed', ['error' => $e->getMessage()]);
                $errors['general'] = 'ذخیره خدمت انجام نشد.';
            }
        }
        $old = $_POST;
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $stmt = db()->prepare('SELECT COUNT(*) FROM appointments WHERE service_id = ?');
            $stmt->execute([$id]);
            $used = (int) $stmt->fetchColumn();
            if ($used > 0) {
                flash_set('error', 'این خدمت در ' . fa_digits($used) . ' نوبت استفاده شده است؛ به‌جای حذف، آن را غیرفعال کنید.');
            } else {
                $stmt = db()->prepare('DELETE FROM services WHERE id = ?');
                $stmt->execute([$id]);
                flash_set('success', 'خدمت حذف شد.');
            }
        } catch (Throwable $e) {
            app_log('error', 'service delete failed', ['error' => $e->getMessage()]);
            flash_set('error', 'حذف خدمت انجام نشد.');
        }
        redirect('services.php');
    }
}

$editId = (int) ($old['id'] ?? $_GET['edit'] ?? 0);
$services = [];
$maxSort = 0;
try {
    $services = db()->query('SELECT * FROM services ORDER BY sort ASC, id ASC')->fetchAll();
    foreach ($services as $service) {
        $maxSort = max($maxSort, (int) $service['sort']);
    }
} catch (Throwable $e) {
    app_log('error', 'services list failed', ['error' => $e->getMessage()]);
}

$editing = null;
if ($editId > 0) {
    foreach ($services as $service) {
        if ((int) $service['id'] === $editId) {
            $editing = $service;
            break;
        }
    }
}
$formTitle = $old['title'] ?? $editing['title'] ?? '';
$formDuration = $old['duration_min'] ?? $editing['duration_min'] ?? 30;
$formSort = $old['sort'] ?? $editing['sort'] ?? ($maxSort + 10);
$formActive = $old ? !empty($old['is_active']) : ($editing ? (bool) $editing['is_active'] : true);

admin_head('خدمات', 'services.php');
admin_flash();
?>
<div class="page-head">
  <div>
    <h1>خدمات</h1>
    <p>خدمات فعال در فرم رزرو نوبت و صفحه اصلی نمایش داده می‌شوند.</p>
  </div>
  <?php if ($editing): ?><a class="abtn" href="services.php">+ خدمت جدید</a><?php endif; ?>
</div>

<?php if ($errors): ?>
<div class="flash error" role="alert"><?php foreach ($errors as $message): ?><div><?= e($message) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<div class="card">
  <h2><?= $editing ? 'ویرایش خدمت' : 'افزودن خدمت' ?></h2>
  <form method="post" action="services.php" enctype="multipart/form-data" data-track-changes>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
    <div class="grid3">
      <label class="field"><span>عنوان</span><input name="title" required maxlength="120" value="<?= e($formTitle) ?>"></label>
      <label class="field"><span>مدت (دقیقه)</span><input type="number" name="duration_min" min="10" max="240" step="5" required value="<?= e($formDuration) ?>"></label>
      <label class="field"><span>ترتیب نمایش</span><input type="number" name="sort" min="0" max="999" value="<?= e($formSort) ?>"></label>
    </div>
    <label class="checkline"><input type="checkbox" name="is_active" value="1" <?= $formActive ? 'checked' : '' ?>> فعال (قابل انتخاب در رزرو آنلاین)</label>
    <label class="field"><span>توضیح خدمت در سایت</span><textarea name="description" maxlength="1500" rows="3"><?= e($old['description'] ?? setting('service_description_' . (int) ($editing['id'] ?? 0), '')) ?></textarea></label>
    <label class="field"><span>تصویر خدمت (JPG، PNG یا WebP تا ۵ مگابایت)</span><input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
    <button class="abtn primary" type="submit"><?= $editing ? 'ذخیره تغییرات' : 'افزودن خدمت' ?></button>
  </form>
</div>

<div class="card">
  <h2>فهرست خدمات</h2>
  <?php if (!$services): ?>
    <div class="empty">هنوز خدمتی ثبت نشده است.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table data-mobile-cards>
        <thead><tr><th>#</th><th>عنوان</th><th>مدت</th><th>ترتیب</th><th>وضعیت</th><th>اقدام</th></tr></thead>
        <tbody>
        <?php foreach ($services as $service): ?>
          <tr>
            <td><?= e(fa_digits($service['id'])) ?></td>
            <td><?= e($service['title']) ?></td>
            <td><?= e(fa_digits($service['duration_min'])) ?> دقیقه</td>
            <td><?= e(fa_digits($service['sort'])) ?></td>
            <td><?= !empty($service['is_active']) ? '<span class="badge confirmed">فعال</span>' : '<span class="badge off">غیرفعال</span>' ?></td>
            <td>
              <div class="actions">
                <a class="abtn sm" href="services.php?edit=<?= (int) $service['id'] ?>">ویرایش</a>
                <form method="post" action="services.php">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $service['id'] ?>">
                  <button class="abtn sm danger" type="submit" data-confirm="این خدمت حذف شود؟">حذف</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php admin_foot(); ?>
