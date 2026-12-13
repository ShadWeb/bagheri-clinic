<?php
declare(strict_types=1);

/** Shared admin chrome. Kept in _core so it can never be requested directly. */

function admin_nav_items(): array
{
    return [
        'index.php'        => 'داشبورد',
        'appointments.php' => 'نوبت‌ها',
        'services.php'     => 'خدمات',
        'content.php'      => 'محتوای سایت',
        'settings.php'     => 'تنظیمات',
        'ai.php'           => 'دستیار',
        'updates.php'      => 'به‌روزرسانی سیستم',
        'password.php'     => 'رمز عبور',
    ];
}

function admin_head(string $title, string $active = ''): void
{
    $user = admin_user();
    $clinicName = (string) setting('name_fa', 'کلینیک دندانپزشکی دکتر باقری');
    ?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | پنل مدیریت</title>
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#26323B">
<link rel="icon" href="../favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="../assets/css/admin.css?v=<?= e(APP_VERSION) ?>">
</head>
<body data-today="<?= e(date('Y-m-d')) ?>">
<header class="adm-header">
  <div class="adm-container">
    <a class="adm-brand" href="index.php">
      <span class="mark" aria-hidden="true">🦷</span>
      <span>پنل مدیریت<small><?= e($clinicName) ?></small></span>
    </a>
    <nav class="adm-nav" aria-label="منوی مدیریت">
      <?php foreach (admin_nav_items() as $href => $label): ?>
        <a href="<?= e($href) ?>" class="<?= $active === $href ? 'on' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <a href="../index.php" target="_blank" rel="noopener">مشاهده سایت ↗</a>
    </nav>
    <div class="adm-user">
      <span><?= e($user['username'] ?? '') ?></span>
      <form method="post" action="logout.php"><?= csrf_field() ?><button class="linkbtn" type="submit">خروج</button></form>
    </div>
  </div>
</header>
<main class="adm-main">
  <div class="adm-container">
<?php
}

function admin_foot(): void
{
    ?>
  </div>
</main>
<script src="../assets/js/jalali.js" defer></script>
<script src="../assets/js/admin.js?v=<?= e(APP_VERSION) ?>" defer></script>
</body>
</html>
<?php
}

function admin_flash(): void
{
    $flash = flash_get();
    if (!$flash) {
        return;
    }
    $type = in_array($flash['type'] ?? '', ['success', 'error', 'info'], true) ? $flash['type'] : 'info';
    echo '<div class="flash ' . e($type) . '" role="status">' . e($flash['message'] ?? '') . '</div>';
}

/** Only allow redirects back to a local admin page, never an absolute URL. */
function admin_safe_return(string $fallback = 'appointments.php'): string
{
    $return = (string) ($_POST['return'] ?? '');
    if ($return !== '' && preg_match('/^[a-z0-9_.-]+\.php(\?[^\s<>"\']*)?$/i', $return) && !str_contains($return, '//')) {
        return $return;
    }
    return $fallback;
}

function admin_status_badge(string $status): string
{
    $labels = [
        'pending'   => 'در انتظار',
        'confirmed' => 'تأییدشده',
        'done'      => 'انجام‌شده',
        'cancelled' => 'لغوشده',
    ];
    return '<span class="badge ' . e($status) . '">' . e($labels[$status] ?? $status) . '</span>';
}
