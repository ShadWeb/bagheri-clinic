<?php
declare(strict_types=1);

function admin_user(): ?array
{
    $user = $_SESSION['admin'] ?? null;
    if ($user === null) {
        return null;
    }

    global $CONFIG;
    $now = time();
    $loginAt = $_SESSION['login_at'] ?? null;
    $lastActivity = $_SESSION['admin_last_activity'] ?? null;
    $credential = $_SESSION['admin_credential'] ?? null;
    $idleTimeout = max(1, (int) ($CONFIG['admin_session_idle_timeout'] ?? 1800));
    $absoluteTimeout = max(1, (int) ($CONFIG['admin_session_absolute_timeout'] ?? 28800));
    if (!is_array($user) || !is_int($user['id'] ?? null) || $user['id'] < 1
        || !is_int($loginAt) || !is_int($lastActivity) || !is_string($credential)
        || $loginAt > $now || $lastActivity > $now || $lastActivity < $loginAt
        || $now - $loginAt >= $absoluteTimeout || $now - $lastActivity >= $idleTimeout) {
        admin_clear_auth();
        return null;
    }

    try {
        $stmt = db()->prepare('SELECT id, username, password_hash FROM admins WHERE id = ?');
        $stmt->execute([$user['id']]);
        $admin = $stmt->fetch();
        if (!$admin || !hash_equals(admin_credential_fingerprint((string) $admin['password_hash']), $credential)) {
            admin_clear_auth();
            return null;
        }
    } catch (Throwable $e) {
        app_log('error', 'admin session validation failed', ['type' => get_class($e)]);
        admin_clear_auth();
        return null;
    }

    $_SESSION['admin_last_activity'] = $now;
    $_SESSION['admin'] = ['id' => (int) $admin['id'], 'username' => (string) $admin['username']];
    return $_SESSION['admin'];
}

function admin_credential_fingerprint(string $passwordHash): string
{
    global $CONFIG;
    return hash_hmac('sha256', $passwordHash, (string) ($CONFIG['app_secret'] ?? ''));
}

/** Forget expired, legacy or revoked admin access, retaining patient state. */
function admin_clear_auth(): void
{
    unset($_SESSION['admin'], $_SESSION['login_at'], $_SESSION['admin_last_activity'], $_SESSION['admin_credential']);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/** Called only after password verification or a successful password update. */
function admin_set_session(array $admin, bool $newLogin = true): bool
{
    if (session_status() === PHP_SESSION_ACTIVE && !session_regenerate_id(true)) {
        admin_clear_auth();
        return false;
    }
    $_SESSION['admin'] = ['id' => (int) $admin['id'], 'username' => (string) $admin['username']];
    $_SESSION['admin_credential'] = admin_credential_fingerprint((string) $admin['password_hash']);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    if ($newLogin) {
        $_SESSION['login_at'] = time();
    }
    $_SESSION['admin_last_activity'] = time();
    return true;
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
    if ($username === '' || $password === '') {
        return false;
    }
    // Reserve an attempt before checking credentials. A successful probe alone
    // cannot establish that the larger, consumed counter can be persisted.
    $bucket = 'login|' . client_ip() . '|' . mb_strtolower($username, 'UTF-8');
    if (!rate_limit_ok($bucket, 5, 900)) {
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
        app_log('warning', 'admin login failed', ['username' => $username]);
        return false;
    }

    if (password_needs_rehash((string) $admin['password_hash'], PASSWORD_DEFAULT)) {
        try {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ? AND password_hash = ?');
            $upd->execute([$newHash, (int) $admin['id'], $admin['password_hash']]);
            if ($upd->rowCount() !== 1) {
                return false;
            }
            $admin['password_hash'] = $newHash;
        } catch (Throwable $e) {
            // Non-fatal.
        }
    }

    if (!admin_set_session($admin)) {
        return false;
    }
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
