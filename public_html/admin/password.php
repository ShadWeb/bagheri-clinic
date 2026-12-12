<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
require __DIR__ . '/../_core/admin_layout.php';
require_admin();

$errors = [];

if (is_post()) {
    admin_require_post();
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['new_password_confirm'] ?? '');
    $user = admin_user();

    if (strlen($new) < 8) {
        $errors[] = 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.';
    }
    if ($new !== $confirm) {
        $errors[] = 'تکرار رمز عبور جدید مطابقت ندارد.';
    }
    if ($current === '') {
        $errors[] = 'رمز عبور فعلی را وارد کنید.';
    }

    if (!$errors) {
        try {
            $stmt = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
            $stmt->execute([(int) ($user['id'] ?? 0)]);
            $hash = $stmt->fetchColumn();
            if (!$hash || !password_verify($current, (string) $hash)) {
                $errors[] = 'رمز عبور فعلی درست نیست.';
            } else {
                $newHash = password_hash($new, PASSWORD_DEFAULT);
                $upd = db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ? AND password_hash = ?');
                $upd->execute([$newHash, (int) $user['id'], $hash]);
                if ($upd->rowCount() !== 1) {
                    throw new RuntimeException('Admin credentials changed concurrently.');
                }
                if (!admin_set_session($user + ['password_hash' => $newHash], false)) {
                    redirect('login.php');
                }
                app_log('info', 'admin password changed', ['username' => $user['username'] ?? '']);
                flash_set('success', 'رمز عبور تغییر کرد.');
                redirect('password.php');
            }
        } catch (Throwable $e) {
            app_log('error', 'password change failed', ['error' => $e->getMessage()]);
            $errors[] = 'تغییر رمز عبور انجام نشد.';
        }
    }
}

admin_head('رمز عبور', 'password.php');
admin_flash();
?>
<div class="page-head">
  <div>
    <h1>تغییر رمز عبور</h1>
    <p>رمز قوی و غیرتکراری انتخاب کنید. پس از تغییر، جلسه فعلی معتبر می‌ماند.</p>
  </div>
</div>

<?php if ($errors): ?>
<div class="flash error" role="alert"><?php foreach ($errors as $message): ?><div><?= e($message) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<div class="card" style="max-width:520px">
  <form method="post" action="password.php" autocomplete="off">
    <?= csrf_field() ?>
    <label class="field"><span>رمز عبور فعلی</span><input type="password" name="current_password" required autocomplete="current-password"></label>
    <label class="field"><span>رمز عبور جدید (حداقل ۸ کاراکتر)</span><input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>
    <label class="field"><span>تکرار رمز عبور جدید</span><input type="password" name="new_password_confirm" required minlength="8" autocomplete="new-password"></label>
    <button class="abtn primary" type="submit">ذخیره رمز جدید</button>
  </form>
</div>
<?php admin_foot(); ?>
