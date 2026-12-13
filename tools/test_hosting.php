<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !getenv('BAGHERI_HOSTING_FIXTURE')) exit(1);
$fixture = require getenv('BAGHERI_HOSTING_FIXTURE');
$site = $fixture['site']; $base = $fixture['base_url']; $mysql = $fixture['mysql'];
if (!preg_match('/\Abagheri_test_[a-f0-9]+\z/', $mysql['db']) || is_file($site . '/config.php')) throw new RuntimeException('Fresh isolated hosting fixture required.');
$checks = 0; $cookie = '';
function hosting_check(string $label, bool $condition): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL hosting: ' . $label);
    $checks++; echo 'PASS: ' . $label, PHP_EOL;
}
function hosting_http(string $path, ?array $body = null, bool $httpsProxy = true): array {
    global $base, $cookie;
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 120, CURLOPT_COOKIE => $cookie]);
    if ($httpsProxy) curl_setopt($curl, CURLOPT_HTTPHEADER, ['X-Forwarded-Proto: https']);
    if ($body !== null) { curl_setopt($curl, CURLOPT_POST, true); curl_setopt($curl, CURLOPT_POSTFIELDS, $body); }
    $raw = curl_exec($curl);
    if (!is_string($raw)) throw new RuntimeException('Hosting HTTP failed: ' . curl_error($curl));
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    $headers = substr($raw, 0, $size);
    if (preg_match('/Set-Cookie:\s*(bagheri_sid=[^;]+)/i', $headers, $match)) $cookie = $match[1];
    return ['status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'body' => substr($raw, $size), 'headers' => $headers];
}
function hosting_csrf(array $response): string {
    if (!preg_match('/name="csrf" value="([a-f0-9]{64})"/', $response['body'], $match)) throw new RuntimeException('Hosting CSRF token missing.');
    return $match[1];
}
$redirect = hosting_http('/', null, false);
hosting_check('Apache redirects HTTP to HTTPS', $redirect['status'] === 301 && str_contains($redirect['headers'], 'Location: https://'));
foreach (['/_core/bootstrap.php', '/.htaccess'] as $path) hosting_check('Apache denies ' . $path, hosting_http($path)['status'] === 403);
$page = hosting_http('/install.php');
hosting_check('installer runs with open_basedir and disabled process functions', $page['status'] === 200 && str_contains($page['body'], 'id="install-form"'));
$fields = ['install_token' => $fixture['token'], 'csrf' => hosting_csrf($page), 'driver' => 'mysql', 'db_host' => $mysql['host'], 'db_port' => (string) $mysql['port'], 'db_name' => $mysql['db'], 'db_user' => $mysql['user'], 'db_pass' => $mysql['pass'], 'base_url' => 'https://baghericlinic.com'];
$probe = hosting_http('/install.php', $fields + ['action' => 'check_database']);
hosting_check('restricted MySQL account passes installer connection check', $probe['status'] === 200 && (json_decode($probe['body'], true)['ok'] ?? false));
$password = bin2hex(random_bytes(16));
$installed = hosting_http('/install.php', $fields + ['username' => 'admin', 'password' => $password, 'password_confirm' => $password, 'name_fa' => 'کلینیک دندانپزشکی دکتر رضا باقری', 'doctor_name' => 'دکتر رضا باقری']);
hosting_check('Apache/MySQL installer creates private config and installation lock', $installed['status'] === 200 && str_contains($installed['body'], 'نصب با موفقیت انجام شد') && is_file($site . '/config.php') && is_file($site . '/storage/installed.lock'));
$config = require $site . '/config.php';
$pdo = new PDO('mysql:host=' . $mysql['host'] . ';port=' . $mysql['port'] . ';dbname=' . $mysql['db'] . ';charset=utf8mb4', $mysql['user'], $mysql['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$engines = $pdo->query('SHOW TABLE STATUS')->fetchAll(PDO::FETCH_ASSOC);
hosting_check('all production tables are InnoDB and first admin is password protected', count($engines) === 9 && !array_filter($engines, static fn($table) => $table['Engine'] !== 'InnoDB') && password_verify($password, (string) $pdo->query('SELECT password_hash FROM admins')->fetchColumn()));
hosting_check('private config and SEO use baghericlinic.com', $config['base_url'] === 'https://baghericlinic.com' && str_contains(file_get_contents($site . '/public_html/sitemap.xml'), 'https://baghericlinic.com/'));
$home = hosting_http('/');
hosting_check('Persian home and services render through Apache/MySQL', $home['status'] === 200 && str_contains($home['body'], 'کلینیک دندانپزشکی دکتر رضا باقری') && count(json_decode(hosting_http('/api/services.php')['body'], true)['services'] ?? []) >= 6);
hosting_check('Apache emits application security headers', str_contains($home['headers'], 'X-Content-Type-Options: nosniff') && str_contains($home['headers'], 'Content-Security-Policy:'));
$login = hosting_http('/admin/login.php');
$login = hosting_http('/admin/login.php', ['csrf' => hosting_csrf($login), 'username' => 'admin', 'password' => $password]);
hosting_check('admin authenticates against MariaDB', $login['status'] === 302 && str_contains($login['headers'], 'index.php'));
$delete = hosting_http('/install.php');
$deleted = hosting_http('/install.php', ['csrf' => hosting_csrf($delete), 'action' => 'self_delete']);
hosting_check('installed wizard can delete itself on Linux', $deleted['status'] === 200 && !is_file($site . '/public_html/install.php'));
// Generate official-format fixtures using a test-only key, never the release key.
$config['test_mode'] = true;
file_put_contents($site . '/config.php', '<?php return ' . var_export($config, true) . ';'); chmod($site . '/config.php', 0640);
putenv('UPDATER_TEST_ROOT=' . $site);
$worker = proc_open([PHP_BINARY, __DIR__ . '/update-fixture.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
fclose($pipes[0]); $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
if (proc_close($worker) !== 0) throw new RuntimeException('Hosting release fixture failed: ' . $stderr);
$originalConfig = hash_file('sha256', $site . '/config.php');
foreach (['failed' => 'rolled_back', 'good' => 'completed'] as $kind => $expected) {
    $page = hosting_http('/admin/updates.php'); $csrf = hosting_csrf($page);
    $upload = hosting_http('/admin/updates.php', ['action' => 'upload', 'csrf' => $csrf, 'package' => new CURLFile($site . '/storage/' . $kind . '.zip', 'application/zip', 'release.zip')]);
    $data = json_decode($upload['body'], true);
    hosting_check($kind . ' signed ZIP stages through Apache', $upload['status'] === 200 && ($data['job']['state'] ?? '') === 'staged');
    $apply = hosting_http('/admin/updates.php', ['action' => 'apply', 'csrf' => $csrf, 'id' => $data['job']['id']]);
    $result = json_decode($apply['body'], true);
    hosting_check($kind . ' update ends in ' . $expected . ' on MariaDB', $apply['status'] === 200 && ($result['job']['state'] ?? '') === $expected);
    hosting_check($kind . ' update preserves config, patient data and deleted installer', hash_file('sha256', $site . '/config.php') === $originalConfig && (int) $pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn() === 1 && !is_file($site . '/public_html/install.php') && !is_file($site . '/storage/update-maintenance.json'));
    hosting_check($kind . ' update leaves PHP, CSS, fonts and htaccess working', hosting_http('/')['status'] === 200 && hosting_http('/assets/css/style.css')['status'] === 200 && hosting_http('/assets/fonts/Vazirmatn-Regular.woff2')['status'] === 200 && hosting_http('/_core/bootstrap.php')['status'] === 403);
}
hosting_check('failed MySQL DDL is fully removed by rollback', !$pdo->query("SHOW TABLES LIKE 'update_failure_probe'")->fetchColumn());
hosting_check('successful MySQL update advances version', json_decode(file_get_contents($site . '/version.json'), true)['version'] === '1.1.1');
echo "PASS: $checks Linux Apache/MariaDB hosting checks.", PHP_EOL;
