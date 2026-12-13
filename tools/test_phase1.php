<?php
declare(strict_types=1);
// Standalone, CLI-only regressions. Never loads the real config or database.
if (PHP_SAPI !== 'cli') exit(1);

final class InstallLockFailureStream
{
    public $context;
    public static string $fault = 'write';
    private int $writes = 0;
    public function url_stat(string $path, int $flags): array|false
    {
        return $path === 'installfault://storage' ? ['mode' => 0040777, 2 => 0040777] : false;
    }
    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return !(self::$fault === 'open' && str_ends_with($path, '/installed.lock'));
    }
    public function stream_lock(int $operation): bool { return true; }
    public function stream_write(string $data): int
    {
        $this->writes++;
        if (self::$fault === 'write' || (self::$fault === 'partial' && $this->writes > 1)) return 0;
        return self::$fault === 'partial' ? min(2, strlen($data)) : strlen($data);
    }
    public function stream_flush(): bool { return self::$fault !== 'flush'; }
    public function unlink(string $path): bool { return true; }
}

if (($argv[1] ?? '') === '--install-worker') {
    stream_wrapper_register('installfault', InstallLockFailureStream::class);
    InstallLockFailureStream::$fault = $argv[4] ?? 'write';
    $_POST = json_decode(base64_decode($argv[3]), true, 32, JSON_THROW_ON_ERROR);
    $_SESSION = ['csrf' => $_POST['csrf'] ?? ''];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_SERVER['SCRIPT_NAME'] = '/install.php';
    ob_start();
    require $argv[2] . '/public_html/install.php';
    $html = ob_get_clean();
    echo json_encode(['status' => http_response_code() ?: 200, 'done' => str_contains($html, 'نصب با موفقیت انجام شد')]);
    exit;
}

$root = dirname(__DIR__);
$run = $root . '/storage/phase1-security-' . bin2hex(random_bytes(8));
mkdir($run, 0775, true);
$checks = 0;
$servers = [];
// Native session edits simulate elapsed time without sleeping or production hooks.
ini_set('session.use_cookies', '0');
session_cache_limiter('');
ob_start();

function phase_check(string $label, bool $condition): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL Phase 1: ' . $label);
    $checks++;
    echo 'PASS: ' . $label . PHP_EOL;
}

function phase_app(string $name, ?array $config = null): string
{
    global $root, $run;
    $app = $run . '/' . $name;
    foreach (['public_html', 'lib', 'content'] as $directory) {
        $source = $root . '/' . $directory;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile() || ($directory !== 'content' && $file->getExtension() !== 'php')) continue;
            $target = $app . '/' . $directory . '/' . substr($file->getPathname(), strlen($source) + 1);
            if (!is_dir(dirname($target))) mkdir(dirname($target), 0775, true);
            copy($file->getPathname(), $target);
        }
    }
    mkdir($app . '/storage/sessions', 0775, true);
    if ($config !== null) phase_config($app, $config);
    return $app;
}

function phase_config(string $app, array $overrides): void
{
    $path = $app . '/config.php';
    $config = is_file($path) ? require $path : [
        'driver' => 'sqlite', 'sqlite_path' => $app . '/storage/clinic.sqlite',
        'storage_path' => $app . '/storage', 'log_path' => $app . '/storage/app.log',
        'app_secret' => 'PHASE1_FIXTURE_ONLY', 'debug' => false,
    ];
    file_put_contents($path, '<?php return ' . var_export(array_replace($config, $overrides), true) . ';');
}

function phase_environment(string $token): array
{
    $environment = getenv();
    unset($environment['BAGHERI_TEST_CONFIG']);
    $environment['BAGHERI_INSTALL_TOKEN'] = $token;
    return $environment;
}

function phase_start(string $app, string $token = '', string $disabledFunctions = ''): array
{
    global $servers;
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorText);
    if (!$socket) throw new RuntimeException('Cannot allocate test port: ' . $errorText);
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $log = $app . '/storage/server-' . bin2hex(random_bytes(4));
    $command = [PHP_BINARY, '-d', 'session.save_path=' . $app . '/storage/sessions', '-d', 'session.gc_probability=0',
        '-d', 'disable_functions=' . $disabledFunctions, '-d', 'opcache.enable=0', '-S', $address, '-t', $app . '/public_html'];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $log . '.out', 'a'], 2 => ['file', $log . '.err', 'a']], $pipes, $app, phase_environment($token));
    if (!is_resource($process)) throw new RuntimeException('Cannot start test server.');
    fclose($pipes[0]);
    $servers[] = $process;
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $connection = @stream_socket_client('tcp://' . $address, $errorNumber, $errorText, 0.05);
        if ($connection) {
            fclose($connection);
            return ['base' => 'http://' . $address, 'app' => $app];
        }
        if (!proc_get_status($process)['running']) throw new RuntimeException('Test server exited: ' . file_get_contents($log . '.err'));
        usleep(25000);
    }
    throw new RuntimeException('Test server did not become ready.');
}

function phase_http(array $server, string $path, array &$client, ?array $body = null, bool $json = false): array
{
    $headers = ['Connection: close'];
    if (isset($client['cookie'])) $headers[] = 'Cookie: ' . $client['cookie'];
    $options = ['method' => $body === null ? 'GET' : 'POST', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10];
    if ($body !== null) {
        $headers[] = $json ? 'Content-Type: application/json' : 'Content-Type: application/x-www-form-urlencoded';
        $options['content'] = $json ? json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : http_build_query($body);
    }
    $options['header'] = implode("\r\n", $headers);
    $stream = fopen($server['base'] . $path, 'rb', false, stream_context_create(['http' => $options]));
    if (!$stream) throw new RuntimeException('Test HTTP request failed: ' . $path);
    $responseHeaders = stream_get_meta_data($stream)['wrapper_data'];
    $text = stream_get_contents($stream);
    fclose($stream);
    clearstatcache();
    preg_match('/\s(\d{3})\s/', $responseHeaders[0], $status);
    foreach ($responseHeaders as $header) {
        if (preg_match('/^Set-Cookie:\s*(bagheri_sid=[^;]+)/i', $header, $cookie)) $client['cookie'] = $cookie[1];
    }
    if (preg_match('/(?:name="csrf"|id="bk-csrf") value="([^"]+)"/', $text, $csrf)) $client['csrf'] = $csrf[1];
    return ['status' => (int) ($status[1] ?? 0), 'text' => $text, 'json' => json_decode($text, true), 'headers' => $responseHeaders];
}

function phase_db(string $app): PDO
{
    return new PDO('sqlite:' . $app . '/storage/clinic.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}

function phase_session(string $app, array $client, ?callable $edit = null): array
{
    if (!preg_match('/^bagheri_sid=([A-Za-z0-9,-]+)$/', $client['cookie'] ?? '', $match)) throw new RuntimeException('Missing fixture session cookie.');
    session_save_path($app . '/storage/sessions');
    session_id($match[1]);
    if (!session_start()) throw new RuntimeException('Cannot open fixture session.');
    if ($edit !== null) $_SESSION = $edit($_SESSION);
    $data = $_SESSION;
    session_write_close();
    return $data;
}

function phase_login(array $server, string $password = 'Phase1-Initial-Password'): array
{
    // Each independent scenario starts with its own allowance, only in the sandbox.
    $bucket = $server['app'] . '/storage/ratelimit/' . hash('sha256', 'login|127.0.0.1|admin') . '.json';
    if (is_file($bucket)) unlink($bucket);
    $client = [];
    phase_http($server, '/admin/login.php', $client);
    $result = phase_http($server, '/admin/login.php', $client, ['csrf' => $client['csrf'], 'username' => 'admin', 'password' => $password]);
    if ($result['status'] !== 302) throw new RuntimeException('Fixture admin login failed.');
    phase_http($server, '/admin/index.php', $client);
    return $client;
}

function phase_install_worker(string $app, array $payload, string $token, string $fault = 'write'): array
{
    $process = proc_open([PHP_BINARY, __FILE__, '--install-worker', $app, base64_encode(json_encode($payload)), $fault],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $app, phase_environment($token));
    if (!is_resource($process)) throw new RuntimeException('Cannot start installer worker.');
    fclose($pipes[0]);
    return [$process, $pipes];
}

function phase_worker_result(array $worker): array
{
    [$process, $pipes] = $worker;
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException('Installer worker failed: ' . $errors);
    clearstatcache();
    return json_decode($output, true, 32, JSON_THROW_ON_ERROR);
}

try {
    $token = str_repeat('a', 64);
    $payload = ['username' => 'admin', 'password' => 'Phase1-Initial-Password', 'password_confirm' => 'Phase1-Initial-Password', 'driver' => 'sqlite', 'base_url' => 'http://127.0.0.1', 'install_token' => $token];
    $app = phase_app('wizard');
    $public = phase_start($app);
    $visitor = [];
    $page = phase_http($public, '/install.php', $visitor);
    phase_check('unprovisioned wizard cannot offer an installation form', !str_contains($page['text'], 'name="install_token"'));
    $blocked = phase_http($public, '/install.php', $visitor, $payload + ['csrf' => $visitor['csrf'] ?? '']);
    phase_check('unprovisioned wizard rejects even an attacker-chosen token', $blocked['status'] === 403 && !is_file($app . '/config.php') && !is_file($app . '/storage/clinic.sqlite'));

    $server = phase_start($app, $token);
    $visitor = [];
    $page = phase_http($server, '/install.php', $visitor);
    phase_check('provisioned wizard accepts a private token without revealing it', str_contains($page['text'], 'name="install_token"') && !str_contains($page['text'], $token));
    foreach (['missing' => null, 'wrong' => str_repeat('b', 64), 'array' => [$token]] as $name => $provided) {
        $request = array_replace($payload, ['csrf' => $visitor['csrf'], 'install_token' => $provided]);
        $blocked = phase_http($server, '/install.php', $visitor, $request);
        phase_check($name . ' setup token cannot create config, database or installation lock', $blocked['status'] === 403 && !file_exists($app . '/config.php') && !file_exists($app . '/storage/clinic.sqlite') && !file_exists($app . '/storage/installed.lock'));
    }
    $blocked = phase_http($server, '/install.php', $visitor, $payload + ['csrf' => 'invalid']);
    phase_check('setup token does not bypass CSRF', !is_file($app . '/config.php') && !is_file($app . '/storage/clinic.sqlite'));
    $installed = phase_http($server, '/install.php', $visitor, $payload + ['csrf' => $visitor['csrf']]);
    phase_check('authorized installation creates exactly one password-protected admin and a lock', str_contains($installed['text'], 'نصب با موفقیت انجام شد') && is_file($app . '/storage/installed.lock') && (int) phase_db($app)->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 1 && password_verify($payload['password'], phase_db($app)->query('SELECT password_hash FROM admins')->fetchColumn()));
    $repeated = phase_http($server, '/install.php', $visitor, array_replace($payload, ['username' => 'attacker', 'csrf' => $visitor['csrf']]));
    phase_check('replaying installation cannot create another admin', (int) phase_db($app)->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 1);
    $anonymous = [];
    phase_http($server, '/admin/login.php', $anonymous);
    $deletion = phase_http($server, '/install.php', $anonymous, ['action' => 'self_delete', 'csrf' => $anonymous['csrf']]);
    phase_check('anonymous CSRF token cannot authorize installer deletion', $deletion['status'] === 403 && is_file($app . '/public_html/install.php'));
    $receipt = phase_session($app, $visitor);
    phase_session($app, $visitor, static fn(array $session) => array_replace($session, ['install_completed_at' => time() - 901]));
    $deletion = phase_http($server, '/install.php', $visitor, ['action' => 'self_delete', 'csrf' => $visitor['csrf']]);
    phase_check('expired installation receipt cannot delete the wizard', $deletion['status'] === 403 && is_file($app . '/public_html/install.php'));
    phase_session($app, $visitor, static fn(array $session) => $receipt);
    $deletion = phase_http($server, '/install.php', $visitor, ['action' => 'self_delete', 'csrf' => $visitor['csrf']]);
    phase_check('fresh installation receipt can delete only its sandbox wizard', $deletion['status'] === 200 && !is_file($app . '/public_html/install.php'));

    $race = phase_app('concurrent-installer');
    $first = phase_install_worker($race, $payload + ['csrf' => 'worker-one'], $token);
    $second = phase_install_worker($race, array_replace($payload, ['username' => 'second', 'csrf' => 'worker-two']), $token);
    $results = [phase_worker_result($first), phase_worker_result($second)];
    phase_check('concurrent installer processes have exactly one first-admin winner', count(array_filter($results, static fn(array $result) => $result['done'])) === 1 && (int) phase_db($race)->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 1);

    $configTokenApp = phase_app('config-token', ['install_token' => $token]);
    $configTokenServer = phase_start($configTokenApp);
    $configClient = [];
    phase_http($configTokenServer, '/install.php', $configClient);
    $configured = phase_http($configTokenServer, '/install.php', $configClient, $payload + ['csrf' => $configClient['csrf']]);
    phase_check('private config token authorizes preconfigured installation', str_contains($configured['text'], 'نصب با موفقیت انجام شد'));

    // Session deadlines, credential changes and logout use real HTTP sessions.
    phase_config($app, ['otp_enabled' => true, 'otp_required' => true]);
    $admin = phase_login($server);
    $state = phase_session($app, $admin);
    phase_check('login records both deadlines and a credential fingerprint', is_int($state['login_at'] ?? null) && is_int($state['admin_last_activity'] ?? null) && strlen($state['admin_credential'] ?? '') === 64 && !isset($state['admin']['password_hash']));
    $oldCookie = $admin['cookie'];
    $oldCsrf = $admin['csrf'];
    phase_session($app, $admin, static fn(array $session) => array_replace($session, ['login_at' => time() - 1801, 'admin_last_activity' => time() - 1800, 'patient' => ['mobile' => '09120000001']]));
    $expired = phase_http($server, '/admin/index.php', $admin);
    $state = phase_session($app, $admin);
    phase_check('idle expiry denies access and clears all admin authentication fields', $expired['status'] === 302 && !array_intersect(['admin', 'login_at', 'admin_last_activity', 'admin_credential'], array_keys($state)));
    phase_check('expiry rotates session and CSRF while preserving patient state', $admin['cookie'] !== $oldCookie && ($state['csrf'] ?? '') !== $oldCsrf && ($state['patient']['mobile'] ?? '') === '09120000001');
    $replay = ['cookie' => $oldCookie];
    phase_check('expired session ID cannot be replayed', phase_http($server, '/admin/index.php', $replay)['status'] === 302);

    foreach (['absolute' => ['login_at' => time() - 28800, 'admin_last_activity' => time()], 'future' => ['login_at' => time() + 60, 'admin_last_activity' => time() + 60], 'malformed' => ['login_at' => '123']] as $label => $timestamps) {
        $admin = phase_login($server);
        phase_session($app, $admin, static fn(array $session) => array_replace($session, $timestamps));
        phase_check($label . ' session cannot access protected routes', phase_http($server, '/admin/index.php', $admin)['status'] === 302);
    }
    $admin = phase_login($server);
    phase_session($app, $admin, static function (array $session): array { unset($session['admin_credential'], $session['admin_last_activity']); return $session; });
    phase_check('legacy sessions require a fresh login', phase_http($server, '/admin/index.php', $admin)['status'] === 302);
    $admin = phase_login($server);
    phase_session($app, $admin, static fn(array $session) => array_replace($session, ['login_at' => time() - 120, 'admin_last_activity' => time() - 60]));
    $before = phase_session($app, $admin);
    phase_http($server, '/', $admin);
    phase_check('public requests do not extend admin idle expiry', phase_session($app, $admin)['admin_last_activity'] === $before['admin_last_activity']);
    phase_http($server, '/admin/index.php', $admin);
    $after = phase_session($app, $admin);
    phase_check('admin activity refreshes idle time without extending absolute expiry', $after['admin_last_activity'] > $before['admin_last_activity'] && $after['login_at'] === $before['login_at']);

    $otherAdmin = phase_login($server);
    $oldCookie = $admin['cookie'];
    $oldCsrf = $admin['csrf'];
    $changed = phase_http($server, '/admin/password.php', $admin, ['csrf' => $admin['csrf'], 'current_password' => $payload['password'], 'new_password' => 'Phase1-Replaced-Password', 'new_password_confirm' => 'Phase1-Replaced-Password']);
    $state = phase_session($app, $admin);
    phase_check('password change keeps the current session with its original absolute deadline', $changed['status'] === 302 && $state['login_at'] === $before['login_at'] && isset($state['admin']));
    phase_check('password change rotates session ID and CSRF', $admin['cookie'] !== $oldCookie && $state['csrf'] !== $oldCsrf);
    phase_check('password change revokes other authenticated sessions', phase_http($server, '/admin/index.php', $otherAdmin)['status'] === 302);
    $stalePost = phase_http($server, '/admin/password.php', $admin, ['csrf' => $oldCsrf]);
    phase_check('pre-change CSRF token cannot mutate authenticated state', $stalePost['status'] === 419);

    $database = phase_db($app);
    $database->exec('ALTER TABLE admins RENAME TO unavailable_admins');
    try {
        phase_check('database validation failure revokes admin access', phase_http($server, '/admin/index.php', $admin)['status'] === 302);
    } finally {
        $database->exec('ALTER TABLE unavailable_admins RENAME TO admins');
    }
    $admin = phase_login($server, 'Phase1-Replaced-Password');
    $database->exec('DELETE FROM admins WHERE username = \'admin\'');
    phase_check('deleted admin cannot retain session access', phase_http($server, '/admin/index.php', $admin)['status'] === 302);
    $database->prepare('INSERT INTO admins (id, username, password_hash) VALUES (1, ?, ?)')->execute(['admin', password_hash('Phase1-Replaced-Password', PASSWORD_DEFAULT)]);
    $admin = phase_login($server, 'Phase1-Replaced-Password');
    $oldCookie = $admin['cookie'];
    phase_http($server, '/admin/logout.php', $admin, ['csrf' => $admin['csrf']]);
    $replay = ['cookie' => $oldCookie];
    phase_check('logout revokes a replayed session cookie', phase_http($server, '/admin/index.php', $replay)['status'] === 302);

    // No cURL in the server process; the test HTTP client uses PHP streams.
    $noCurl = phase_start($app, '', 'curl_init');
    $patient = [];
    $home = phase_http($noCurl, '/', $patient);
    phase_check('missing cURL does not disable the OTP requirement in the UI', str_contains($home['text'], 'data-otp-enabled="1"') && str_contains($home['text'], 'data-otp-required="1"'));
    foreach (['otp-send', 'otp-verify'] as $endpoint) {
        $result = phase_http($noCurl, '/api/' . $endpoint . '.php', $patient, ['csrf' => $patient['csrf'], 'mobile' => '09120000001', 'code' => '123456'], true);
        phase_check($endpoint . ' returns a safe unavailable response without cURL', $result['status'] === 503 && ($result['json']['ok'] ?? true) === false);
    }
    $booking = ['csrf' => $patient['csrf'], 'website' => '', 'name' => 'Phase1 Patient', 'phone' => '09120000001', 'service_id' => 1, 'date' => date('Y-m-d', strtotime('+3 days')), 'time' => '09:00'];
    $count = (int) $database->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
    $denied = phase_http($noCurl, '/api/book.php', $patient, $booking, true);
    phase_check('missing cURL cannot bypass OTP on direct booking', $denied['status'] === 401 && !empty($denied['json']['otp_required']) && (int) $database->query('SELECT COUNT(*) FROM appointments')->fetchColumn() === $count);
    phase_session($app, $patient, static fn(array $session) => array_replace($session, ['patient' => ['mobile' => '09120000002']]));
    phase_check('OTP verification for another mobile cannot authorize booking', phase_http($noCurl, '/api/book.php', $patient, $booking, true)['status'] === 401);
    for ($days = 1; $days <= 14; $days++) {
        $booking['date'] = date('Y-m-d', strtotime('+' . $days . ' days'));
        $slots = phase_http($noCurl, '/api/slots.php?date=' . $booking['date'] . '&service_id=1', $patient);
        if (!empty($slots['json']['slots'])) break;
    }
    if (empty($slots['json']['slots'])) throw new RuntimeException('Fixture has no bookable slots.');
    $booking['time'] = $slots['json']['slots'][0];
    phase_session($app, $patient, static fn(array $session) => array_replace($session, ['patient' => ['mobile' => $booking['phone']]]));
    $verified = phase_http($noCurl, '/api/book.php', $patient, $booking, true);
    phase_check('previously verified matching patient can still book during cURL outage', $verified['status'] === 201 && !empty($verified['json']['appointment']['id']));
    $count = (int) $database->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
    phase_session($app, $patient, static function (array $session): array { unset($session['patient']); return $session; });
    phase_config($app, ['ai_enabled' => true, 'ai_api_key' => 'PHASE1_MOCK_ONLY', 'ai_model' => 'fixture', 'ai_base_url' => 'http://127.0.0.1:1/v1', 'otp_api_base' => 'invalid-url']);
    $chatToken = str_repeat('c', 48);
    phase_session($app, $patient, static fn(array $session) => array_replace($session, ['chat_proposal' => ['token' => $chatToken, 'expires' => time() + 600, 'data' => $booking]]));
    $chat = phase_http($server, '/api/chat.php', $patient, ['csrf' => $patient['csrf'], 'website' => '', 'operation' => 'confirm', 'proposal_token' => $chatToken], true);
    phase_check('unavailable OTP provider cannot bypass verification through chat confirmation', $chat['status'] === 401 && !empty($chat['json']['otp_required']) && (int) $database->query('SELECT COUNT(*) FROM appointments')->fetchColumn() === $count);

    // A real storage outage must deny login, including correct credentials.
    phase_config($app, ['storage_path' => $app . '/storage/blocked']);
    file_put_contents($app . '/storage/blocked', 'not a directory');
    $blockedLogin = [];
    phase_http($server, '/admin/login.php', $blockedLogin);
    $result = phase_http($server, '/admin/login.php', $blockedLogin, ['csrf' => $blockedLogin['csrf'], 'username' => 'admin', 'password' => 'Phase1-Replaced-Password']);
    phase_check('rate-limiter storage outage denies even valid admin credentials', $result['status'] === 200 && !isset(phase_session($app, $blockedLogin)['admin']));
    $result = phase_http($server, '/api/book.php', $patient, $booking, true);
    phase_check('rate-limiter storage outage denies public booking', $result['status'] === 429 && (int) $database->query('SELECT COUNT(*) FROM appointments')->fetchColumn() === $count);

    foreach (['open', 'write', 'partial', 'flush'] as $fault) {
        $failedLock = phase_app('failed-install-lock-' . $fault, ['install_token' => $token, 'storage_path' => 'installfault://storage']);
        $failure = phase_worker_result(phase_install_worker($failedLock, $payload + ['csrf' => 'fault-worker'], $token, $fault));
        phase_check('installation lock ' . $fault . ' failure cannot leave an active first admin', !$failure['done'] && (int) phase_db($failedLock)->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0);
        phase_check('installation lock ' . $fault . ' failure rolls back seeded settings and services', (int) phase_db($failedLock)->query('SELECT COUNT(*) FROM settings')->fetchColumn() === 0 && (int) phase_db($failedLock)->query('SELECT COUNT(*) FROM services')->fetchColumn() === 0);
        phase_config($failedLock, ['storage_path' => $failedLock . '/storage']);
        $retry = phase_worker_result(phase_install_worker($failedLock, $payload + ['csrf' => 'retry-worker'], $token));
        phase_check('authorized installation can recover after ' . $fault . ' failure', $retry['done'] && (int) phase_db($failedLock)->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 1);
    }

    echo "PASS: $checks Phase 1 security regressions; artifacts: $run\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\nArtifacts: $run\n");
    $exitCode = 1;
} finally {
    foreach ($servers as $process) {
        if (!is_resource($process)) continue;
        if (proc_get_status($process)['running']) proc_terminate($process);
        proc_close($process);
    }
    ob_end_flush();
}
exit($exitCode ?? 0);
