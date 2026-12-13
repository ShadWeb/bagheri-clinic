<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
if (($argv[1] ?? '') === '--replace-self') {
    require $argv[2];
    update_atomic(__FILE__, '<?php echo "replacement";', 0644);
    echo 'self replaced';
    exit;
}
$source = dirname(__DIR__);
$run = $source . '/storage/update-tests-' . bin2hex(random_bytes(8));
mkdir($run . '/site/storage', 0700, true);
define('APP_ROOT', $run . '/site'); define('WEB_ROOT', APP_ROOT . '/public_html');
$CONFIG = ['driver' => 'sqlite', 'sqlite_path' => APP_ROOT . '/storage/clinic.sqlite', 'storage_path' => APP_ROOT . '/storage', 'log_path' => APP_ROOT . '/storage/app.log', 'app_secret' => 'fixture-only'];
// Optional dedicated MySQL fixture, provisioned by the Linux hosting runner.
if (getenv('BAGHERI_MYSQL_TEST_CONFIG')) {
    $mysqlFixture = require getenv('BAGHERI_MYSQL_TEST_CONFIG');
    if (empty($mysqlFixture['test_mode']) || ($mysqlFixture['driver'] ?? '') !== 'mysql'
        || !preg_match('/\Abagheri_test_[a-f0-9]+\z/', (string) ($mysqlFixture['mysql']['db'] ?? ''))) throw new RuntimeException('Dedicated MySQL test configuration required.');
    $CONFIG = array_replace($CONFIG, $mysqlFixture);
    $CONFIG['storage_path'] = APP_ROOT . '/storage';
    $CONFIG['log_path'] = APP_ROOT . '/storage/app.log';
}
require $source . '/public_html/_core/helpers.php';
require $source . '/public_html/_core/db.php';
require $source . '/public_html/_core/auth.php';
require $source . '/lib/update.php';
$checks = 0;
function update_check(string $label, bool $condition): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL updates: ' . $label);
    $checks++; echo 'PASS: ' . $label . PHP_EOL;
}
function put_update_file(string $path, string $contents): void {
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0755, true);
    file_put_contents($path, $contents);
}
$key = openssl_pkey_new(['config' => __DIR__ . '/openssl.cnf', 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
if (!$key) throw new RuntimeException('Fixture signing key failed.');
put_update_file(APP_ROOT . '/lib/update-public.pem', openssl_pkey_get_details($key)['key']);
put_update_file(APP_ROOT . '/version.json', '{"version":"1.0.0","schema":1}');
put_update_file(APP_ROOT . '/config.php', '<?php /* private owner config */');
put_update_file(APP_ROOT . '/public_html/assets/img/owner.webp', 'owner-custom-image');
put_update_file(APP_ROOT . '/public_html/uploads/تصویر.webp', 'patient-upload');
put_update_file(APP_ROOT . '/public_html/install.php', '<?php /* existing installer */');
put_update_file(APP_ROOT . '/public_html/test-code.php', '<?php /* original application */');
put_update_file(APP_ROOT . '/tools/cloudflare-worker-proxy.js', 'original proxy');
chmod(APP_ROOT . '/public_html/test-code.php', 0644);
put_update_file(APP_ROOT . '/content/clinic.json', '{"owner":"keep"}');
if (db_driver() === 'mysql' && db()->query('SHOW TABLES')->fetch()) throw new RuntimeException('MySQL test database must be empty.');
$identity = db_driver() === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT PRIMARY KEY AUTO_INCREMENT';
$engine = db_driver() === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
db()->exec('CREATE TABLE admins (id ' . $identity . ', username VARCHAR(60), password_hash TEXT)' . $engine);
$adminHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
db()->prepare('INSERT INTO admins (id,username,password_hash) VALUES (1,?,?)')->execute(['admin', $adminHash]);
foreach (['services', 'appointments', 'settings', 'days_off'] as $table) db()->exec('CREATE TABLE ' . $table . ' (id ' . $identity . ', value TEXT)' . $engine);
db()->exec("INSERT INTO appointments (id,value) VALUES (90,'patient data')");
db()->exec("INSERT INTO appointments (id,value) VALUES (120,'deleted row')"); db()->exec('DELETE FROM appointments WHERE id=120');
app_migrate(db(), db_driver(), app_migrations());

function fixture_release(string $version = '1.1.0', ?array $migrations = null, ?callable $alter = null): string {
    global $key, $run;
    $migrations ??= app_migrations();
    $files = [
        'version.json' => json_encode(['version' => $version, 'schema' => count($migrations)]),
        'public_html/_core/bootstrap.php' => '<?php /* fixture bootstrap */',
        'public_html/admin/updates.php' => '<?php /* fixture update page */',
        'lib/update.php' => '<?php /* fixture updater */',
        'lib/migrations.php' => '<?php /* fixture registry */',
        'public_html/test-code.php' => '<?php /* new application */',
        'public_html/new-file.php' => '<?php /* newly added file */',
        'public_html/new-directory/nested/added.php' => '<?php /* nested new file */',
        'tools/cloudflare-worker-proxy.js' => 'updated proxy',
        'public_html/assets/img/owner.webp' => 'package-image',
        'content/clinic.json' => '{"package":"default"}',
        'lib/update-public.pem' => 'an untrusted replacement key',
    ];
    $manifest = ['format' => 1, 'product' => 'bagheri-clinic', 'version' => $version, 'min_version' => '1.0.0', 'php' => '8.1.0', 'schema' => count($migrations), 'migrations' => $migrations, 'files' => []];
    foreach ($files as $path => $bytes) $manifest['files'][$path] = ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
    if ($alter) $alter($manifest, $files);
    $bytes = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    openssl_sign($bytes, $signature, $key, OPENSSL_ALGO_SHA256);
    $file = $run . '/release-' . bin2hex(random_bytes(6)) . '.zip';
    $zip = new ZipArchive(); $zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL);
    $zip->addFromString('manifest.json', $bytes); $zip->addFromString('manifest.sig', base64_encode($signature));
    foreach ($files as $path => $contents) $zip->addFromString($path, $contents);
    $zip->close(); return $file;
}
function reject_release(string $label, string $file): void {
    $rejected = false;
    try { update_stage($file, 1); } catch (Throwable $e) { $rejected = true; }
    update_check($label, $rejected);
}
try {
    $self = APP_ROOT . '/replace-self.php'; copy(__FILE__, $self);
    $worker = proc_open([PHP_BINARY, $self, '--replace-self', $source . '/lib/update.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]); $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    update_check('executing PHP script can replace itself', proc_close($worker) === 0 && $output === 'self replaced' && file_get_contents($self) === '<?php echo "replacement";');
    $valid = fixture_release();
    $unsigned = fixture_release(); $zip = new ZipArchive(); $zip->open($unsigned); $zip->deleteName('manifest.sig'); $zip->close();
    reject_release('unsigned package is rejected', $unsigned);
    $signature = fixture_release(); $zip->open($signature); $zip->addFromString('manifest.sig', base64_encode(str_repeat('x', 256))); $zip->close();
    reject_release('untrusted digital signature is rejected', $signature);
    $tampered = fixture_release(); $zip->open($tampered); $zip->addFromString('public_html/test-code.php', 'tampered'); $zip->close();
    reject_release('tampered signed file is rejected', $tampered);
    reject_release('same version is rejected', fixture_release('1.0.0'));
    reject_release('downgrade is rejected', fixture_release('0.9.0'));
    reject_release('incompatible minimum version is rejected', fixture_release('1.1.0', null, static function (&$manifest, &$files) { $manifest['min_version'] = '9.0.0'; }));
    foreach (['../escape.php', '/absolute.php', 'C:/evil.php', 'public_html/../evil.php', 'public_html\\evil.php', 'config.php', 'public_html/uploads/evil.php', 'storage/clinic.sqlite'] as $path) {
        $archive = fixture_release('1.1.0', null, static function (&$manifest, &$files) use ($path) { $files[$path] = 'bad'; $manifest['files'][$path] = ['size' => 3, 'sha256' => hash('sha256', 'bad')]; });
        reject_release('unsafe/protected path rejected: ' . $path, $archive);
    }
    $symlink = fixture_release(); $zip->open($symlink); $zip->setExternalAttributesName('public_html/test-code.php', ZipArchive::OPSYS_UNIX, 0120777 << 16); $zip->close();
    reject_release('archive symlink is rejected', $symlink);
    $extra = fixture_release(); $zip->open($extra); $zip->addFromString('public_html/unsigned.php', '<?php'); $zip->close();
    reject_release('unsigned extra file is rejected', $extra);
    $duplicate = fixture_release(); $zip->open($duplicate); $zip->addFromString('PUBLIC_HTML/test-code.php', '<?php'); $zip->close();
    reject_release('case-insensitive duplicate path is rejected', $duplicate);
    reject_release('file/directory collision is rejected before staging', fixture_release('1.1.0', null, static function (&$manifest, &$files) {
        $files['public_html/new-directory'] = 'collision';
        $manifest['files']['public_html/new-directory'] = ['size' => 9, 'sha256' => hash('sha256', 'collision')];
    }));
    $badMigration = app_migrations(); $badMigration[] = ['id' => 2, 'name' => 'failure fixture', 'sqlite' => ['CREATE TABLE rollback_probe (id INTEGER)', 'INVALID SQL'], 'mysql' => ['CREATE TABLE rollback_probe (id INT) ENGINE=InnoDB', "UPDATE appointments SET value='failed migration' WHERE id=90", 'INVALID SQL']];
    $job = update_stage(fixture_release('1.1.0', $badMigration), 1);
    update_check('valid signed upload stages without touching live files', $job['state'] === 'staged' && str_contains(file_get_contents(APP_ROOT . '/public_html/test-code.php'), 'original'));
    $failed = update_apply($job['id']);
    update_check('failed migration triggers automatic rollback', $failed['state'] === 'rolled_back' && update_current_version() === '1.0.0');
    update_check('rollback restores overwritten files and removes newly added files', str_contains(file_get_contents(APP_ROOT . '/public_html/test-code.php'), 'original') && !is_file(APP_ROOT . '/public_html/new-file.php'));
    update_check('rollback restores proxy and removes new directories', file_get_contents(APP_ROOT . '/tools/cloudflare-worker-proxy.js') === 'original proxy' && !is_dir(APP_ROOT . '/public_html/new-directory'));
    clearstatcache();
    update_check('rollback restores original public file permissions', PHP_OS_FAMILY === 'Windows' || (fileperms(APP_ROOT . '/public_html/test-code.php') & 0777) === 0644);
    update_check('rollback preserves patient records and removes failed schema changes', db()->query('SELECT value FROM appointments WHERE id=90')->fetchColumn() === 'patient data' && !db_table_exists('rollback_probe'));
    db()->exec("INSERT INTO appointments (value) VALUES ('sequence check')");
    update_check('database rollback preserves deleted-row auto-increment history', (int) db()->lastInsertId() === 121);
    update_check('rollback restores service after maintenance', !is_file(APP_ROOT . '/storage/update-maintenance.json'));
    $good = update_apply(update_stage($valid, 1)['id']);
    update_check('valid signed release applies and advances version', $good['state'] === 'completed' && update_current_version() === '1.1.0');
    $diagnostics = file_get_contents(update_job_dir($good['id']) . '/diagnostics.jsonl');
    update_check('diagnostics record resources and file completion without patient data', str_contains($diagnostics, 'memory_limit') && str_contains($diagnostics, 'file_completed') && !str_contains($diagnostics, 'patient data'));
    update_check('completed progress counts installed files', $good['files_done'] === $good['files_total'] && !empty($good['updated_at']));
    clearstatcache();
    update_check('new and replaced public files remain readable by Apache', PHP_OS_FAMILY === 'Windows' || ((fileperms(APP_ROOT . '/public_html/new-directory/nested/added.php') & 0777) === 0644 && (fileperms(APP_ROOT . '/public_html/test-code.php') & 0777) === 0644));
    $completedState = file_get_contents(update_job_dir($good['id']) . '/job.json');
    try { update_apply($good['id']); } catch (RuntimeException $expected) { }
    update_check('reapplying a completed job cannot overwrite its journal', file_get_contents(update_job_dir($good['id']) . '/job.json') === $completedState && update_current_version() === '1.1.0');
    update_check('owner config, uploaded images and clinic content are preserved', file_get_contents(APP_ROOT . '/config.php') === '<?php /* private owner config */' && file_get_contents(APP_ROOT . '/public_html/assets/img/owner.webp') === 'owner-custom-image' && file_get_contents(APP_ROOT . '/public_html/uploads/تصویر.webp') === 'patient-upload' && file_get_contents(APP_ROOT . '/content/clinic.json') === '{"owner":"keep"}');
    update_check('release cannot replace its pinned verification key', file_get_contents(APP_ROOT . '/lib/update-public.pem') === openssl_pkey_get_details($key)['key']);
    update_check('private complete file and database backups exist', is_file(update_job_dir($good['id']) . '/backup/files/config.php') && is_file(update_job_dir($good['id']) . '/backup/files/public_html/uploads/تصویر.webp') && is_file(update_job_dir($good['id']) . '/backup/database.jsonl'));
    $job = update_stage(fixture_release('1.2.0'), 1);
    put_update_file(update_job_dir($job['id']) . '/stage/public_html/test-code.php', 'tampered stage');
    update_check('staged-file tampering fails before applying', update_apply($job['id'])['state'] === 'failed' && update_current_version() === '1.1.0');
    $job = update_stage(fixture_release('1.2.0'), 1);
    put_update_file(update_job_dir($job['id']) . '/stage/manifest.sig', 'changed metadata');
    update_check('staged signature tampering fails before applying', update_apply($job['id'])['state'] === 'failed' && update_current_version() === '1.1.0');
    $job = update_stage(fixture_release('1.2.0'), 1);
    put_update_file(update_job_dir($job['id']) . '/backup', 'deny backup directory');
    update_check('backup persistence failure prevents all live changes', update_apply($job['id'])['state'] === 'failed' && update_current_version() === '1.1.0');
    $job = update_stage(fixture_release('1.2.0'), 1);
    update_files_snapshot($job);
    $job['database_checksum'] = update_database_snapshot(db(), db_driver(), update_job_dir($job['id']) . '/backup/database.jsonl');
    $job['mutating'] = true; $job['written'] = ['public_html/test-code.php'];
    put_update_file(APP_ROOT . '/public_html/test-code.php', 'interrupted update');
    db()->exec("UPDATE appointments SET value='interrupted' WHERE id=90");
    update_progress($job, 'applying', 50, 'Interrupted process fixture');
    update_atomic(APP_ROOT . '/storage/update-maintenance.json', json_encode(['id' => $job['id']]));
    $originalBackup = update_read(update_job_dir($job['id']) . '/backup/files/public_html/test-code.php');
    put_update_file(update_job_dir($job['id']) . '/backup/files/public_html/test-code.php', 'damaged backup');
    try { update_recover(); } catch (RuntimeException $expected) { }
    update_check('corrupt backup keeps maintenance active and patient data protected', is_file(APP_ROOT . '/storage/update-maintenance.json') && db()->query('SELECT value FROM appointments WHERE id=90')->fetchColumn() === 'interrupted');
    put_update_file(update_job_dir($job['id']) . '/backup/files/public_html/test-code.php', $originalBackup);
    db()->exec('DROP TABLE admins');
    $_SESSION = ['admin' => ['id' => 1, 'username' => 'admin'], 'login_at' => time(), 'admin_last_activity' => time(), 'admin_credential' => admin_credential_fingerprint($adminHash)];
    update_check('authenticated admin can recover when interrupted DDL removed admins', update_recovery_admin());
    $_SESSION['admin_credential'] = 'invalid';
    update_check('recovery backup cannot authorize an invalid admin credential', !update_recovery_admin());
    $_SESSION['admin_credential'] = admin_credential_fingerprint($adminHash);
    $_SESSION['login_at'] = $_SESSION['admin_last_activity'] = time() - 28801;
    update_check('recovery backup cannot extend expired admin access', !update_recovery_admin());
    update_recover();
    update_check('interrupted update automatically recovers files and database', update_job($job['id'])['state'] === 'rolled_back' && str_contains(file_get_contents(APP_ROOT . '/public_html/test-code.php'), 'new application') && db()->query('SELECT value FROM appointments WHERE id=90')->fetchColumn() === 'patient data');
    update_check('successful recovery leaves maintenance mode', !is_file(APP_ROOT . '/storage/update-maintenance.json'));
    echo "PASS: $checks updater security/backup/rollback regressions; artifacts: $run\n";
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\nArtifacts: $run\n"); exit(1); }
