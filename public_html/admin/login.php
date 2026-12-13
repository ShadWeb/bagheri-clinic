<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
$loginDestination = is_file(app_update_storage() . '/update-maintenance.json') ? 'updates.php' : 'index.php';

if (admin_logged_in()) {
    redirect($loginDestination);
}

$error = '';
$throttled = false;
$username = '';

if (is_post()) {
    if (!csrf_ok($_POST['csrf'] ?? '')) {
        $error = 'نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($username === '' || $password === '') {
            $error = 'نام کاربری و رمز عبور را وارد کنید.';
        } elseif (admin_authenticate($username, $password)) {
            redirect($loginDestination);
        } else {
            $error = 'نام کاربری یا رمز عبور درست نیست.';
            $throttled = admin_login_throttled($username);
            if ($throttled) {
                $error = 'تعداد تلاش‌های ناموفق زیاد است. ۱۵ دقیقه دیگر دوباره تلاش کنید.';
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ورود به پنل مدیریت | کلینیک دکتر باقری</title>
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#26323B">
<link rel="icon" href="../favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <div class="brand"><span class="mark">🦷</span><span>پنل مدیریت کلینیک</span></div>
    <h1>ورود مدیر</h1>
    <p class="sub">برای مدیریت نوبت‌ها و تنظیمات وارد شوید.</p>
    <?php if ($loginDestination === 'updates.php'): ?><div class="flash info">سایت در حالت نگهداری است. پس از ورود، وضعیت آپدیت و بازیابی بررسی می‌شود.</div><?php endif; ?>

    <?php if ($error !== ''): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <label class="field"><span>نام کاربری</span>
        <input name="username" required value="<?= e($username) ?>" autocomplete="username" maxlength="30" <?= $throttled ? 'disabled' : '' ?>>
      </label>
      <label class="field"><span>رمز عبور</span>
        <input type="password" name="password" required autocomplete="current-password" <?= $throttled ? 'disabled' : '' ?>>
      </label>
      <button class="abtn primary" type="submit" style="width:100%;min-height:48px" <?= $throttled ? 'disabled' : '' ?>>ورود</button>
    </form>

    <p class="hint" style="margin-top:16px;text-align:center"><a href="../index.php">← بازگشت به سایت</a></p>
  </div>
</div>
</body>
</html>
