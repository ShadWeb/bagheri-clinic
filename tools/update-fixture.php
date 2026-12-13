<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !getenv('UPDATER_TEST_ROOT')) exit(1);
$root = getenv('UPDATER_TEST_ROOT');
if (!is_file($root . '/config.php')) exit(1);
$config = require $root . '/config.php';
if (empty($config['test_mode']) || !in_array($config['driver'], ['sqlite', 'mysql'], true)) exit(1);
if ($config['driver'] === 'mysql' && !preg_match('/\Abagheri_test_[a-f0-9]+\z/', (string) ($config['mysql']['db'] ?? ''))) exit(1);
function update_fixture_db(array $config): PDO {
    if ($config['driver'] === 'sqlite') return new PDO('sqlite:' . $config['sqlite_path']);
    $mysql = $config['mysql'];
    return new PDO('mysql:host=' . $mysql['host'] . ';port=' . $mysql['port'] . ';dbname=' . $mysql['db'] . ';charset=utf8mb4', $mysql['user'], $mysql['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
if (($argv[1] ?? '') === 'hold') {
    $guard = fopen($root . '/storage/system-update.guard', 'c+b'); flock($guard, LOCK_EX);
    file_put_contents($root . '/storage/update-maintenance.json', json_encode(['id' => $argv[2]]));
    echo "ready\n"; fflush(STDOUT);
    fgets(STDIN);
    unlink($root . '/storage/update-maintenance.json'); flock($guard, LOCK_UN); fclose($guard); exit;
}
if (($argv[1] ?? '') === 'check') {
    $pdo = update_fixture_db($config);
    echo json_encode(['version' => json_decode(file_get_contents($root . '/version.json'), true)['version'], 'patients' => $pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn(), 'config' => hash_file('sha256', $root . '/config.php'), 'image' => file_get_contents($root . '/public_html/uploads/owner.webp')]); exit;
}
require dirname(__DIR__) . '/lib/migrations.php';
$currentVersion = json_decode(file_get_contents($root . '/version.json'), true)['version'];
$parts = array_map('intval', explode('.', $currentVersion));
$nextVersion = $parts[0] . '.' . $parts[1] . '.' . ($parts[2] + 1);
$options = ['config' => __DIR__ . '/openssl.cnf', 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
$key = openssl_pkey_new($options);
if (!$key) throw new RuntimeException('Fixture signing failed.');
file_put_contents($root . '/lib/update-public.pem', openssl_pkey_get_details($key)['key']);
if (!is_dir($root . '/public_html/uploads')) mkdir($root . '/public_html/uploads', 0755, true);
file_put_contents($root . '/public_html/uploads/owner.webp', 'owner upload preserved');
$pdo = update_fixture_db($config);
$pdo->exec("INSERT INTO appointments (name,phone,slot_date,slot_time,status,active_flag,source,created_at) VALUES ('Update Patient','09127777777','2026-12-30','09:00','pending',1,'online','2026-12-12 10:00:00')");
foreach (['good', 'failed'] as $kind) {
    $migrations = app_migrations();
    if ($kind === 'failed') $migrations[] = ['id' => 2, 'name' => 'rollback test', 'sqlite' => ['CREATE TABLE update_failure_probe (id INTEGER)', 'INVALID MIGRATION'], 'mysql' => ['CREATE TABLE update_failure_probe (id INT) ENGINE=InnoDB', "UPDATE appointments SET name='failed migration'", 'INVALID MIGRATION']];
    $files = [];
    foreach (['public_html', 'lib', 'content'] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file->isFile()) continue;
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (str_starts_with($relative, 'public_html/uploads/')) continue;
            $files[$relative] = file_get_contents($file->getPathname());
        }
    }
    $files['version.json'] = json_encode(['version' => $nextVersion, 'schema' => count($migrations)]);
    $manifest = ['format' => 1, 'product' => 'bagheri-clinic', 'version' => $nextVersion, 'min_version' => '1.0.0', 'php' => '8.1.0', 'schema' => count($migrations), 'migrations' => $migrations, 'files' => []];
    foreach ($files as $path => $bytes) $manifest['files'][$path] = ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
    $raw = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    openssl_sign($raw, $signature, $key, OPENSSL_ALGO_SHA256);
    $zip = new ZipArchive(); $zip->open($root . '/storage/' . $kind . '.zip', ZipArchive::CREATE | ZipArchive::EXCL);
    $zip->addFromString('manifest.json', $raw); $zip->addFromString('manifest.sig', base64_encode($signature));
    foreach ($files as $path => $bytes) $zip->addFromString($path, $bytes);
    $zip->close();
}
file_put_contents($root . '/storage/invalid.zip', 'not a ZIP');
echo "Updater packages and patient fixture ready.\n";
