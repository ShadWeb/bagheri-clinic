<?php
declare(strict_types=1);

function admin_user(): ?array
{
    $user = $_SESSION['admin'] ?? null;
    return is_array($user) ? $user : null;
}

function admin_logged_in(): bool
{
    return admin_user() !== null;
}

function require_admin(): void
{
    if (!admin_logged_in()) {
        redirect('login.php');
    }
}

/** Throttle login attempts per IP + username. */
function admin_login_throttled(string $username): bool
{
    $bucket = 'login|' . client_ip() . '|' . mb_strtolower($username, 'UTF-8');
    return !rate_limit_ok($bucket, 5, 900, false);
}

function admin_authenticate(string $username, string $password): bool
{
    $username = trim($username);
    if ($username === '' || $password === '' || admin_login_throttled($username)) {
        return false;
    }
    try {
        $stmt = db()->prepare('SELECT id, username, password_hash FROM admins WHERE username = ?');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();
    } catch (Throwable $e) {
        app_log('error', 'admin login db error', ['error' => $e->getMessage()]);
        return false;
    }

    if (!$admin || !password_verify($password, (string) $admin['password_hash'])) {
        rate_limit_ok('login|' . client_ip() . '|' . mb_strtolower($username, 'UTF-8'), 5, 900, true);
        app_log('warning', 'admin login failed', ['username' => $username]);
        return false;
    }

    if (password_needs_rehash((string) $admin['password_hash'], PASSWORD_DEFAULT)) {
        try {
            $upd = db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?');
            $upd->execute([password_hash($password, PASSWORD_DEFAULT), (int) $admin['id']]);
        } catch (Throwable $e) {
            // Non-fatal.
        }
    }

    session_regenerate_id(true);
    $_SESSION['admin'] = [
        'id'       => (int) $admin['id'],
        'username' => (string) $admin['username'],
    ];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['login_at'] = time();
    app_log('info', 'admin login', ['username' => $admin['username']]);
    return true;
}

function admin_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
    }
    session_destroy();
}

function admin_require_post(): void
{
    if (!is_post()) {
        http_response_code(405);
        exit('Method Not Allowed');
    }
    if (!csrf_ok($_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.');
    }
}

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}
