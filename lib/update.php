<?php
declare(strict_types=1);
require_once __DIR__ . '/maintenance.php';
require_once __DIR__ . '/migrations.php';

/** Replace on the same filesystem, without unlinking the live file first. */
function update_atomic(string $path, string $contents, int $mode = 0600): void
{
    $temporary = dirname($path) . '/.' . basename($path) . '.' . bin2hex(random_bytes(8)) . '.tmp';
    $handle = null;
    $previous = null;
    try {
        $handle = @fopen($temporary, 'x+b');
        if (!$handle) throw new RuntimeException('Could not create replacement file.');
        // Set the final permissions before publication; Apache must be able to
        // read static files and .htaccess immediately after the rename.
        if (!@chmod($temporary, $mode)) throw new RuntimeException('Could not set replacement permissions.');
        $offset = 0; $length = strlen($contents);
        while ($offset < $length) {
            $written = @fwrite($handle, substr($contents, $offset));
            if ($written === false || $written === 0) throw new RuntimeException('Could not persist replacement file.');
            $offset += $written;
        }
        if (!@fflush($handle) || (function_exists('fsync') && !@fsync($handle))) throw new RuntimeException('Could not flush replacement file.');
        if (!@fclose($handle)) throw new RuntimeException('Could not close replacement file.');
        $handle = null;
        if (!@rename($temporary, $path)) {
            // Windows cannot overwrite a PHP script mapped by the executing
            // request. Moving it aside works; Linux keeps the atomic rename.
            if (PHP_OS_FAMILY !== 'Windows' || !is_file($path)) throw new RuntimeException('Could not replace update file.');
            $previous = $temporary . '.previous';
            if (!@rename($path, $previous)) throw new RuntimeException('Could not move the previous update file.');
            if (!@rename($temporary, $path)) {
                if (!@rename($previous, $path)) throw new RuntimeException('Could not restore the previous update file.');
                $previous = null;
                throw new RuntimeException('Could not publish replacement file.');
            }
        }
        clearstatcache(true, $path);
    } finally {
        if (is_resource($handle)) fclose($handle);
        if (is_file($temporary)) @unlink($temporary);
        if ($previous !== null && is_file($path)) @unlink($previous);
    }
}

function update_read(string $path): string
{
    $bytes = @file_get_contents($path);
    if (!is_string($bytes)) throw new RuntimeException('Could not read update file.');
    return $bytes;
}

function update_job_dir(string $id): string
{
    if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) throw new RuntimeException('Invalid update identifier.');
    return app_update_storage() . '/updates/' . $id;
}

function update_save(array $job): void
{
    $job['updated_at'] = date('c');
    update_atomic(update_job_dir($job['id']) . '/job.json', json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

/** Private diagnostics contain release paths and resource limits, never config or patient data. */
function update_event(array &$job, string $event, array $context = []): void
{
    $job['updated_at'] = date('c');
    $entry = ['at' => $job['updated_at'], 'event' => $event, 'context' => $context];
    $path = update_job_dir($job['id']) . '/diagnostics.jsonl';
    $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    if (@file_put_contents($path, $line, FILE_APPEND | LOCK_EX) !== strlen($line)) {
        error_log('Clinic updater: could not persist diagnostics for job ' . $job['id']);
        return; // Diagnostic storage must never prevent rollback from its journal.
    }
    @chmod($path, 0600);
}

function update_job(string $id): array
{
    $raw = @file_get_contents(update_job_dir($id) . '/job.json');
    if ($raw === false) throw new RuntimeException('Update not found.');
    $job = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($job) || ($job['id'] ?? '') !== $id) throw new RuntimeException('Invalid update state.');
    return $job;
}

function update_progress(array &$job, string $state, int $progress, string $message): void
{
    $job['state'] = $state; $job['progress'] = $progress;
    $job['logs'][] = ['at' => date('c'), 'message' => $message];
    update_event($job, $state);
    update_save($job);
}

function update_public_job(array $job): array
{
    return array_intersect_key($job, array_flip(['id', 'state', 'progress', 'version', 'from_version', 'logs', 'error', 'created_at', 'updated_at', 'current_file', 'files_done', 'files_total']));
}

function update_valid_path(string $path): bool
{
    if ($path === '' || strlen($path) > 240 || str_contains($path, '\\') || str_contains($path, ':') || str_contains($path, "\0")
        || str_starts_with($path, '/') || preg_match('/[^A-Za-z0-9_.\/-]/', $path)) return false;
    foreach (explode('/', $path) as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..' || str_ends_with($segment, '.')
            || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|\z)/i', $segment)) return false;
    }
    return true;
}

function update_allowed_path(string $path): bool
{
    if (!update_valid_path($path)) return false;
    if (in_array($path, ['version.json', 'config.sample.php', 'schema.sql', 'README.md', 'CHANGELOG.md', 'PROJECT_MAP.md', 'HOSTING-VERIFICATION.md', 'storage/.gitkeep', 'tools/cloudflare-worker-proxy.js'], true)) return true;
    if (!preg_match('#\A(?:public_html|lib|content)/#', $path)) return false;
    if (preg_match('#(?:\A|/)(?:uploads?|storage|config|\.git|\.env)(?:[./]|\z)#i', $path)) return false;
    if (preg_match('/\.(?:sqlite3?|db|log|bak|zip|pem\.key|key|tmp|ini)\z/i', $path)) return false;
    return true;
}

function update_target(string $path): string
{
    if (!update_valid_path($path)) throw new RuntimeException('Unsafe destination path.');
    $current = APP_ROOT;
    foreach (explode('/', $path) as $part) {
        $current .= '/' . $part;
        if (is_link($current)) throw new RuntimeException('Symbolic links are not update destinations.');
    }
    return $current;
}

function update_current_version(): string
{
    $release = json_decode((string) @file_get_contents(APP_ROOT . '/version.json'), true);
    return is_array($release) && preg_match('/\A\d+\.\d+\.\d+\z/', (string) ($release['version'] ?? '')) ? $release['version'] : '1.0.0';
}

function update_verify_archive(string $archive, bool $requireUpgrade = true): array
{
    global $CONFIG;
    if (!extension_loaded('zip') || !extension_loaded('openssl')) throw new RuntimeException('ZIP and OpenSSL are required.');
    if (!is_file($archive) || filesize($archive) > 64 * 1024 * 1024) throw new RuntimeException('ZIP exceeds the 64 MB limit.');
    $zip = new ZipArchive();
    if ($zip->open($archive, ZipArchive::RDONLY) !== true) throw new RuntimeException('ZIP cannot be opened.');
    try {
        if ($zip->numFiles > 4000) throw new RuntimeException('Too many archive entries.');
        $seen = []; $total = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);
            $name = $entry['name'];
            if (!update_valid_path($name) || isset($seen[strtolower($name)])) throw new RuntimeException('Unsafe or duplicate ZIP path.');
            $seen[strtolower($name)] = $name;
            $zip->getExternalAttributesIndex($index, $os, $attributes);
            $type = ($attributes >> 16) & 0170000;
            if ($type !== 0 && $type !== 0100000) throw new RuntimeException('ZIP links and special entries are forbidden.');
            if (($entry['encryption_method'] ?? 0) !== 0 || $entry['size'] > 20 * 1024 * 1024) throw new RuntimeException('Encrypted or oversized ZIP entry.');
            $total += $entry['size'];
            if ($total > 256 * 1024 * 1024) throw new RuntimeException('Expanded ZIP is too large.');
        }
        $manifestRaw = $zip->getFromName('manifest.json', 2 * 1024 * 1024 + 1);
        $signature = $zip->getFromName('manifest.sig', 16385);
        if (!is_string($manifestRaw) || strlen($manifestRaw) > 2 * 1024 * 1024 || !is_string($signature)) throw new RuntimeException('Release manifest or signature missing.');
        $publicKey = @file_get_contents((string) ($CONFIG['update_public_key'] ?? APP_ROOT . '/lib/update-public.pem'));
        $decodedSignature = base64_decode(trim($signature), true);
        if (!$publicKey || !$decodedSignature || openssl_verify($manifestRaw, $decodedSignature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) throw new RuntimeException('Release signature is not trusted.');
        $manifest = json_decode($manifestRaw, true, 32, JSON_THROW_ON_ERROR);
        if (($manifest['product'] ?? '') !== 'bagheri-clinic' || ($manifest['format'] ?? 0) !== 1
            || !preg_match('/\A\d+\.\d+\.\d+\z/', (string) ($manifest['version'] ?? ''))
            || !preg_match('/\A\d+\.\d+\.\d+\z/', (string) ($manifest['min_version'] ?? ''))
            || !is_array($manifest['files'] ?? null) || !is_array($manifest['migrations'] ?? null)) throw new RuntimeException('Invalid release manifest.');
        if ($requireUpgrade && (version_compare($manifest['version'], update_current_version(), '<=') || version_compare(update_current_version(), $manifest['min_version'], '<'))) throw new RuntimeException('Release is older, identical or incompatible with this site.');
        if (version_compare(PHP_VERSION, (string) ($manifest['php'] ?? '8.1.0'), '<')) throw new RuntimeException('Release requires a newer PHP version.');
        if (count($manifest['files']) + 2 !== $zip->numFiles) throw new RuntimeException('ZIP contains unsigned or missing files.');
        foreach ($manifest['files'] as $name => $file) {
            if (!is_string($name) || !update_allowed_path($name) || !is_array($file) || !is_int($file['size'] ?? null)
                || $file['size'] < 0 || !preg_match('/\A[a-f0-9]{64}\z/', (string) ($file['sha256'] ?? ''))) throw new RuntimeException('Invalid signed file entry.');
            $parent = dirname($name);
            while ($parent !== '.') {
                if (isset($seen[strtolower($parent)])) throw new RuntimeException('ZIP file conflicts with a directory.');
                $parent = dirname($parent);
            }
            $entry = $zip->statName($name);
            if (!$entry || $entry['size'] !== $file['size'] || $file['size'] > 20 * 1024 * 1024) throw new RuntimeException('Signed file size mismatch.');
            $bytes = $zip->getFromName($name);
            if (!is_string($bytes) || !hash_equals($file['sha256'], hash('sha256', $bytes))) throw new RuntimeException('Signed file checksum mismatch.');
        }
        foreach (['version.json', 'public_html/_core/bootstrap.php', 'public_html/admin/updates.php', 'lib/update.php', 'lib/migrations.php'] as $required) {
            if (!isset($manifest['files'][$required])) throw new RuntimeException('Release structure is incomplete.');
        }
        $version = json_decode((string) $zip->getFromName('version.json'), true, 8, JSON_THROW_ON_ERROR);
        if (($version['version'] ?? '') !== $manifest['version'] || ($version['schema'] ?? null) !== ($manifest['schema'] ?? null)) throw new RuntimeException('Release version metadata mismatch.');
        $last = 0;
        foreach ($manifest['migrations'] as $migration) {
            if (!is_int($migration['id'] ?? null) || $migration['id'] <= $last || !is_array($migration['sqlite'] ?? null) || !is_array($migration['mysql'] ?? null)) throw new RuntimeException('Invalid release migrations.');
            $last = $migration['id'];
        }
        if (($manifest['schema'] ?? -1) !== $last) throw new RuntimeException('Release schema version mismatch.');
        return $manifest;
    } finally { $zip->close(); }
}

function update_stage(string $archive, int $adminId): array
{
    $manifest = update_verify_archive($archive);
    $id = bin2hex(random_bytes(16)); $directory = update_job_dir($id);
    if (!@mkdir($directory . '/stage', 0700, true)) throw new RuntimeException('Private staging is not writable.');
    @chmod(dirname($directory), 0700);
    if (!copy($archive, $directory . '/release.zip')) throw new RuntimeException('Could not stage the upload.');
    @chmod($directory . '/release.zip', 0600);
    $zip = new ZipArchive(); $zip->open($directory . '/release.zip', ZipArchive::RDONLY);
    try {
        foreach (array_merge(array_keys($manifest['files']), ['manifest.json', 'manifest.sig']) as $name) {
            $path = $directory . '/stage/' . $name;
            if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true)) throw new RuntimeException('Could not create private staging path.');
            $bytes = $zip->getFromName($name);
            if (!is_string($bytes)) throw new RuntimeException('Could not read staged file.');
            update_atomic($path, $bytes);
        }
    } finally { $zip->close(); }
    $job = ['id' => $id, 'state' => 'staged', 'progress' => 10, 'version' => $manifest['version'], 'from_version' => update_current_version(),
        'admin_id' => $adminId, 'created_at' => date('c'), 'logs' => [['at' => date('c'), 'message' => 'امضا، ساختار، نسخه و همهٔ فایل‌ها تأیید شدند.']],
        'manifest' => $manifest, 'mutating' => false, 'written' => []];
    update_save($job);
    return $job;
}

function update_quote(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function update_database_snapshot(PDO $pdo, string $driver, string $path): string
{
    $schema = []; $extras = [];
    if ($driver === 'sqlite') {
        foreach ($pdo->query("SELECT type,name,sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 0 ELSE 1 END")->fetchAll(PDO::FETCH_ASSOC) as $object) {
            if ($object['type'] === 'table') $schema[$object['name']] = $object['sql']; else $extras[] = $object['sql'];
        }
    } else {
        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $object) {
            if ($object[1] !== 'BASE TABLE') throw new RuntimeException('Automatic snapshots require a database without views.');
            $name = $object[0];
            $status = $pdo->query('SHOW TABLE STATUS WHERE Name = ' . $pdo->quote($name))->fetch(PDO::FETCH_ASSOC);
            if (($status['Engine'] ?? '') !== 'InnoDB') throw new RuntimeException('Automatic updates require InnoDB tables.');
            $columns = $pdo->query('SHOW COLUMNS FROM ' . update_quote($name))->fetchAll(PDO::FETCH_ASSOC);
            foreach ($columns as $column) {
                if (preg_match('/(?:VIRTUAL|STORED|PERSISTENT) GENERATED/i', (string) $column['Extra'])) throw new RuntimeException('Automatic updates require tables without generated columns.');
            }
            $schema[$name] = $pdo->query('SHOW CREATE TABLE ' . update_quote($name))->fetch(PDO::FETCH_NUM)[1];
        }
        if ($pdo->query('SHOW TRIGGERS')->fetch()) throw new RuntimeException('Automatic MySQL snapshots require a database without triggers.');
    }
    $handle = @fopen($path, 'x+b');
    if (!$handle) throw new RuntimeException('Database backup is not writable.');
    @chmod($path, 0600);
    $write = static function (array $row) use ($handle): void {
        $bytes = json_encode($row, JSON_THROW_ON_ERROR) . "\n";
        $offset = 0;
        while ($offset < strlen($bytes)) {
            $written = fwrite($handle, substr($bytes, $offset));
            if ($written === false || $written === 0) throw new RuntimeException('Database backup write failed.');
            $offset += $written;
        }
    };
    try {
        $sequences = [];
        if ($driver === 'sqlite' && $pdo->query("SELECT name FROM sqlite_master WHERE name='sqlite_sequence'")->fetchColumn()) $sequences = $pdo->query('SELECT name,seq FROM sqlite_sequence')->fetchAll(PDO::FETCH_ASSOC);
        $write(['format' => 1, 'driver' => $driver, 'tables' => $schema, 'extras' => $extras, 'sequences' => $sequences]);
        foreach ($schema as $table => $ddl) {
            $statement = $pdo->query('SELECT * FROM ' . update_quote($table));
            while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
                foreach ($row as &$value) if (is_string($value)) $value = ['base64' => base64_encode($value)];
                unset($value);
                $write(['table' => $table, 'row' => $row]);
            }
        }
        if (!fflush($handle) || (function_exists('fsync') && !fsync($handle))) throw new RuntimeException('Database backup flush failed.');
    } finally { fclose($handle); }
    return hash_file('sha256', $path);
}

function update_database_restore(PDO $pdo, string $driver, string $path, string $checksum): void
{
    if (!is_file($path) || !hash_equals($checksum, (string) hash_file('sha256', $path))) throw new RuntimeException('Database backup integrity failed.');
    $handle = fopen($path, 'rb');
    $header = json_decode((string) fgets($handle), true, 64, JSON_THROW_ON_ERROR);
    if (($header['format'] ?? 0) !== 1 || ($header['driver'] ?? '') !== $driver) throw new RuntimeException('Invalid database backup.');
    $pdo->exec($driver === 'sqlite' ? 'PRAGMA foreign_keys = OFF' : 'SET FOREIGN_KEY_CHECKS = 0');
    try {
        if ($driver === 'sqlite') {
            $pdo->beginTransaction();
            $objects = $pdo->query("SELECT type,name FROM sqlite_master WHERE type IN ('view','table') AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'view' THEN 0 ELSE 1 END")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($objects as $object) $pdo->exec('DROP ' . strtoupper($object['type']) . ' IF EXISTS ' . update_quote($object['name']));
        } else {
            foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) $pdo->exec('DROP TABLE IF EXISTS ' . update_quote($table));
        }
        foreach ($header['tables'] as $sql) $pdo->exec($sql);
        $statements = [];
        while (($line = fgets($handle)) !== false) {
            $entry = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
            $table = $entry['table']; $row = $entry['row'];
            if (!isset($header['tables'][$table])) throw new RuntimeException('Invalid backup table.');
            if (!isset($statements[$table])) $statements[$table] = $pdo->prepare('INSERT INTO ' . update_quote($table) . ' (' . implode(',', array_map('update_quote', array_keys($row))) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')');
            $values = [];
            foreach ($row as $value) $values[] = is_array($value) ? base64_decode($value['base64'], true) : $value;
            $statements[$table]->execute($values);
        }
        foreach ($header['extras'] as $sql) $pdo->exec($sql);
        if ($driver === 'sqlite') {
            if ($header['sequences']) {
                $pdo->exec('DELETE FROM sqlite_sequence');
                foreach ($header['sequences'] as $sequence) $pdo->prepare('INSERT INTO sqlite_sequence (name,seq) VALUES (?,?)')->execute([$sequence['name'], $sequence['seq']]);
            }
            if ($pdo->query('PRAGMA foreign_key_check')->fetch()) throw new RuntimeException('Restored database failed foreign-key checks.');
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    } finally {
        fclose($handle);
        $pdo->exec($driver === 'sqlite' ? 'PRAGMA foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 1');
    }
}

/** Snapshot all deployed files, including config and uploaded media, into private storage. */
function update_files_snapshot(array &$job): void
{
    $directory = update_job_dir($job['id']) . '/backup/files';
    if (!@mkdir($directory, 0700, true)) throw new RuntimeException('File backup directory is not writable.');
    $paths = [];
    foreach (['public_html', 'lib', 'content'] as $root) {
        if (!is_dir(APP_ROOT . '/' . $root)) continue;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT . '/' . $root, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isLink()) throw new RuntimeException('Symbolic links in deployed files need manual backup.');
            if ($file->isFile()) $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen(APP_ROOT) + 1));
        }
    }
    foreach (['config.php', 'config.sample.php', 'version.json', 'manifest.json', 'manifest.sig', 'schema.sql', 'README.md', 'CHANGELOG.md', 'PROJECT_MAP.md', 'HOSTING-VERIFICATION.md', 'tools/cloudflare-worker-proxy.js'] as $path) if (is_file(APP_ROOT . '/' . $path)) $paths[] = $path;
    $job['backup_files'] = [];
    foreach ($paths as $path) {
        // The snapshot also accepts owner media with Persian filenames.
        $source = APP_ROOT . '/' . $path; $target = $directory . '/' . $path;
        $resolved = realpath($source);
        if (!$resolved || !str_starts_with(str_replace('\\', '/', $resolved), str_replace('\\', '/', realpath(APP_ROOT)) . '/')) throw new RuntimeException('Backup source escapes the application.');
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true)) throw new RuntimeException('File backup directory failed.');
        $hash = hash_file('sha256', $source);
        if (!copy($source, $target) || !hash_equals($hash, (string) hash_file('sha256', $target))) throw new RuntimeException('File backup verification failed.');
        @chmod($target, 0600);
        $job['backup_files'][$path] = ['sha256' => $hash, 'mode' => fileperms($source) & 0777];
    }
    update_save($job);
}

function update_preserve(string $path): bool
{
    if (in_array($path, ['storage/.gitkeep', 'lib/update-public.pem'], true)) return true;
    if (in_array($path, ['content/clinic.json', 'public_html/robots.txt', 'public_html/sitemap.xml'], true) && is_file(APP_ROOT . '/' . $path)) return true;
    if (str_starts_with($path, 'public_html/assets/img/') && is_file(APP_ROOT . '/' . $path)) return true;
    if ($path === 'public_html/install.php' && !is_file(APP_ROOT . '/' . $path)) return true;
    return false;
}

function update_restore(array &$job): void
{
    $directory = update_job_dir($job['id']);
    update_progress($job, 'rolling_back', 90, 'خطا رخ داد؛ فایل‌ها و پایگاه داده از پشتیبان بازیابی می‌شوند.');
    foreach (array_reverse($job['written']) as $path) {
        $target = update_target($path);
        if (isset($job['backup_files'][$path])) {
            $source = $directory . '/backup/files/' . $path;
            if (!hash_equals($job['backup_files'][$path]['sha256'], (string) hash_file('sha256', $source))) throw new RuntimeException('File backup integrity failed.');
            update_atomic($target, update_read($source), $job['backup_files'][$path]['mode']);
        } elseif (is_file($target) && !unlink($target)) throw new RuntimeException('Could not remove a newly installed file.');
        if (function_exists('opcache_invalidate')) @opcache_invalidate($target, true);
    }
    update_database_restore(db(), db_driver(), $directory . '/backup/database.jsonl', $job['database_checksum']);
    foreach (array_reverse($job['created_dirs'] ?? []) as $path) {
        $target = update_target($path);
        if (is_dir($target) && !@rmdir($target)) throw new RuntimeException('Could not remove a newly installed directory.');
    }
    update_progress($job, 'rolled_back', 100, 'نسخهٔ قبلی و داده‌ها با موفقیت بازگردانده شدند.');
}

/** MySQL DDL may have been interrupted while the admins table was absent. */
function update_recovery_admin(): bool
{
    $marker = app_update_storage() . '/update-maintenance.json';
    if (!is_file($marker)) return false;
    $now = time();
    global $CONFIG;
    $user = $_SESSION['admin'] ?? null;
    $login = $_SESSION['login_at'] ?? null; $activity = $_SESSION['admin_last_activity'] ?? null;
    $credential = $_SESSION['admin_credential'] ?? null;
    if (!is_array($user) || !is_int($user['id'] ?? null) || $user['id'] < 1 || !is_string($credential)
        || !is_int($login) || !is_int($activity) || $login > $now || $activity > $now || $activity < $login
        || $now - $login >= max(1, (int) ($CONFIG['admin_session_absolute_timeout'] ?? 28800))
        || $now - $activity >= max(1, (int) ($CONFIG['admin_session_idle_timeout'] ?? 1800))) return false;
    $handle = null;
    try {
        $active = json_decode(update_read($marker), true, 8, JSON_THROW_ON_ERROR);
        $job = update_job($active['id']);
        if (empty($job['mutating']) || in_array($job['state'], ['completed', 'rolled_back'], true)) return false;
        $backup = update_job_dir($job['id']) . '/backup/database.jsonl';
        if (!hash_equals((string) ($job['database_checksum'] ?? ''), (string) @hash_file('sha256', $backup))) return false;
        $handle = @fopen($backup, 'rb');
        if (!$handle) return false;
        $header = json_decode((string) fgets($handle), true, 64, JSON_THROW_ON_ERROR);
        if (($header['format'] ?? 0) !== 1 || !isset($header['tables']['admins'])) return false;
        while (($line = fgets($handle)) !== false) {
            $entry = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
            $adminId = $entry['row']['id'] ?? 0;
            $adminId = is_array($adminId) ? base64_decode($adminId['base64'], true) : $adminId;
            if (($entry['table'] ?? '') !== 'admins' || (int) $adminId !== $user['id']) continue;
            $hash = $entry['row']['password_hash'] ?? null;
            $hash = is_array($hash) ? base64_decode($hash['base64'], true) : $hash;
            if (!is_string($hash) || !hash_equals(admin_credential_fingerprint($hash), $credential)) return false;
            $_SESSION['admin_last_activity'] = $now;
            return true;
        }
    } catch (Throwable $ignored) { return false; }
    finally { if (is_resource($handle)) fclose($handle); }
    return false;
}

function update_recover(): void
{
    $marker = app_update_storage() . '/update-maintenance.json';
    if (!is_file($marker)) return;
    $guard = @fopen(app_update_storage() . '/system-update.guard', 'c+b');
    if (!$guard || !flock($guard, LOCK_EX | LOCK_NB)) { if (is_resource($guard)) fclose($guard); return; }
    try {
        clearstatcache(true, $marker);
        if (!is_file($marker)) return;
        $active = json_decode((string) file_get_contents($marker), true, 8, JSON_THROW_ON_ERROR);
        $job = update_job($active['id']);
        if (!in_array($job['state'], ['completed', 'rolled_back'], true)) {
            $job['error'] ??= 'اجرای قبلی آپدیت ناتمام مانده است؛ علت قطع پردازش در لاگ PHP هاست بررسی شود.';
            update_event($job, 'interrupted_recovery', ['last_file' => $job['current_file'] ?? end($job['written']), 'previous_state' => $job['state']]);
            if (!empty($job['mutating'])) update_restore($job);
            else update_progress($job, 'failed', 100, 'به‌روزرسانی پیش از تغییر سایت متوقف شد؛ نسخهٔ قبلی فعال است.');
        }
        if (!unlink($marker)) throw new RuntimeException('Could not leave maintenance mode.');
    } finally { flock($guard, LOCK_UN); fclose($guard); }
}

function update_apply(string $id): array
{
    $guard = @fopen(app_update_storage() . '/system-update.guard', 'c+b');
    if (!$guard || !flock($guard, LOCK_EX | LOCK_NB)) { if (is_resource($guard)) fclose($guard); throw new RuntimeException('Another update or request is still active. Retry shortly.'); }
    $marker = app_update_storage() . '/update-maintenance.json';
    $leaveMaintenance = true;
    $ownsMaintenance = false;
    try {
        // Reload under the exclusive lock: another request may already have
        // applied this job while this request was starting.
        $job = update_job($id);
        if ($job['state'] !== 'staged') throw new RuntimeException('Update is not ready to apply.');
        $diagnosticActive = true;
        $reserve = str_repeat('x', 262144);
        register_shutdown_function(static function () use (&$job, &$diagnosticActive, &$reserve): void {
            $reserve = null;
            if (!$diagnosticActive) return;
            $last = error_get_last();
            try {
                $job['error'] = 'پردازش آپدیت پیش از پایان متوقف شد. گزارش تشخیصی را بررسی کنید.';
                $message = (string) ($last['message'] ?? '');
                $reason = str_contains($message, 'Allowed memory size') ? 'memory_limit' : (str_contains($message, 'Maximum execution time') ? 'execution_timeout' : 'unexpected_shutdown');
                update_event($job, 'process_shutdown', ['reason' => $reason, 'php_error_type' => $last['type'] ?? null, 'file' => isset($last['file']) ? basename($last['file']) : null, 'line' => $last['line'] ?? null, 'last_file' => $job['current_file'] ?? null, 'peak_memory' => memory_get_peak_usage(true)]);
                update_save($job);
            } catch (Throwable $ignored) { error_log('Clinic updater: could not persist shutdown diagnostics.'); }
        });
        update_event($job, 'apply_started', ['php' => PHP_VERSION, 'sapi' => PHP_SAPI, 'memory_limit' => ini_get('memory_limit'), 'max_execution_time' => ini_get('max_execution_time'), 'free_bytes' => disk_free_space(app_update_storage())]);
        $directory = update_job_dir($id);
        if (is_file($marker)) throw new RuntimeException('An interrupted update must be recovered first.');
        $manifest = update_verify_archive($directory . '/release.zip');
        if ($manifest !== $job['manifest']) throw new RuntimeException('Staged release changed.');
        $archive = new ZipArchive();
        if ($archive->open($directory . '/release.zip', ZipArchive::RDONLY) !== true) throw new RuntimeException('Staged archive cannot be read.');
        try {
            foreach (['manifest.json', 'manifest.sig'] as $metadata) {
                if ($archive->getFromName($metadata) !== update_read($directory . '/stage/' . $metadata)) throw new RuntimeException('Staged release metadata changed.');
            }
        } finally { $archive->close(); }
        $plan = []; $modes = [];
        foreach (array_merge(array_keys($manifest['files']), ['manifest.json', 'manifest.sig']) as $path) {
            if (update_preserve($path)) continue;
            $target = update_target($path);
            if (file_exists($target) && !is_file($target)) throw new RuntimeException('An update destination is not a regular file.');
            $parent = dirname($target);
            while (!is_dir($parent)) {
                if (file_exists($parent)) throw new RuntimeException('An update directory is occupied by a file.');
                $parent = dirname($parent);
            }
            if (!is_writable($parent) || (is_file($target) && !is_writable($target))) throw new RuntimeException('An application file or directory is not writable.');
            $expected = $manifest['files'][$path]['sha256'] ?? hash_file('sha256', $directory . '/stage/' . $path);
            if (!hash_equals($expected, (string) hash_file('sha256', $directory . '/stage/' . $path))) throw new RuntimeException('Staged file integrity failed.');
            $plan[] = $path;
            $modes[$path] = is_file($target) ? fileperms($target) & 0777 : (str_starts_with($path, 'public_html/') ? 0644 : 0640);
        }
        if (disk_free_space(app_update_storage()) < 3 * array_sum(array_column($manifest['files'], 'size')) + 16 * 1024 * 1024) throw new RuntimeException('Insufficient space for backups and staging.');
        update_atomic($marker, json_encode(['id' => $id], JSON_THROW_ON_ERROR));
        $ownsMaintenance = true;
        update_progress($job, 'backing_up', 20, 'حالت نگهداری فعال شد؛ پشتیبان کامل فایل‌ها تهیه می‌شود.');
        update_files_snapshot($job);
        $job['database_checksum'] = update_database_snapshot(db(), db_driver(), $directory . '/backup/database.jsonl');
        update_progress($job, 'backed_up', 40, 'پشتیبان فایل‌ها و پایگاه داده ذخیره و بررسی شد.');
        $job['mutating'] = true;
        $job['created_dirs'] = [];
        $job['files_total'] = count($plan); $job['files_done'] = 0;
        update_progress($job, 'applying', 45, 'فایل‌های نسخهٔ امضاشده در حال جایگزینی هستند.');
        foreach ($plan as $path) {
            $job['current_file'] = $path;
            $target = update_target($path);
            $missing = []; $parent = dirname($path);
            while ($parent !== '.' && !is_dir(update_target($parent))) { $missing[] = $parent; $parent = dirname($parent); }
            foreach (array_reverse($missing) as $relative) {
                // Journal before mkdir so interruption can also recover an
                // empty directory created immediately before process death.
                $job['created_dirs'][] = $relative; update_save($job);
                if (!mkdir(update_target($relative), str_starts_with($relative, 'public_html/') ? 0755 : 0750)) throw new RuntimeException('Application directory could not be created.');
            }
            $job['written'][] = $path; update_save($job);
            update_event($job, 'file_started', ['path' => $path]);
            update_atomic($target, update_read($directory . '/stage/' . $path), $modes[$path]);
            if (function_exists('opcache_invalidate')) @opcache_invalidate($target, true);
            $job['files_done']++;
            $job['progress'] = 45 + (int) floor(29 * $job['files_done'] / $job['files_total']);
            update_event($job, 'file_completed', ['path' => $path]);
            update_save($job);
        }
        update_progress($job, 'migrating', 75, 'مهاجرت‌های پایگاه داده در حال اجرا هستند.');
        app_migrate(db(), db_driver(), $manifest['migrations']);
        update_progress($job, 'verifying', 90, 'نسخه، فایل‌ها و سلامت پایگاه داده بررسی می‌شوند.');
        foreach ($plan as $path) {
            $expected = $manifest['files'][$path]['sha256'] ?? hash_file('sha256', $directory . '/stage/' . $path);
            if (!hash_equals($expected, (string) hash_file('sha256', update_target($path)))) throw new RuntimeException('Installed file verification failed.');
        }
        foreach (['admins', 'appointments', 'services', 'settings', 'days_off'] as $table) db()->query('SELECT COUNT(*) FROM ' . update_quote($table))->fetchColumn();
        if (update_current_version() !== $manifest['version']) throw new RuntimeException('Installed version verification failed.');
        update_progress($job, 'completed', 100, 'به‌روزرسانی کامل شد. تنظیمات، تصاویر و اطلاعات بیماران حفظ شدند.');
    } catch (Throwable $e) {
        if (!isset($job) || ($job['state'] !== 'staged' && !$ownsMaintenance)) throw $e;
        $job['error'] = $e->getMessage();
        try { update_event($job, 'apply_error', ['type' => get_class($e), 'last_file' => $job['current_file'] ?? null]); } catch (Throwable $ignored) { }
        if (!empty($job['mutating'])) {
            try { update_restore($job); }
            catch (Throwable $restoreError) {
                $leaveMaintenance = false;
                update_progress($job, 'recovery_required', 100, 'بازیابی کامل نشد. سایت برای حفاظت از داده‌ها در حالت نگهداری باقی ماند؛ دوباره وارد همین بخش شوید تا بازیابی تکرار شود.');
                app_log('error', 'update recovery failed', ['type' => get_class($restoreError), 'job' => $id]);
            }
        } else update_progress($job, 'failed', 100, 'به‌روزرسانی پیش از تغییر سایت متوقف شد.');
        app_log('error', 'system update failed', ['type' => get_class($e), 'job' => $id]);
    } finally {
        $diagnosticActive = false;
        if ($ownsMaintenance && $leaveMaintenance && is_file($marker)) @unlink($marker);
        flock($guard, LOCK_UN); fclose($guard);
    }
    return $job;
}
