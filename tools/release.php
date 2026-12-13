<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
$action = $argv[1] ?? 'build';
$keyPath = getenv('BAGHERI_SIGNING_KEY') ?: $root . '/_build/signing/release-private.pem';
$publicPath = $root . '/lib/update-public.pem';
if ($action === 'keygen') {
    if (is_file($keyPath) || is_file($publicPath)) throw new RuntimeException('Signing key already exists; refusing replacement.');
    if (!is_dir(dirname($keyPath))) mkdir(dirname($keyPath), 0700, true);
    $options = ['config' => __DIR__ . '/openssl.cnf', 'private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $key = openssl_pkey_new($options);
    if (!$key || !openssl_pkey_export($key, $private, null, $options)) throw new RuntimeException('Signing key generation failed.');
    if (file_put_contents($keyPath, $private, LOCK_EX) !== strlen($private)) throw new RuntimeException('Signing key could not be saved.');
    chmod($keyPath, 0600);
    $public = openssl_pkey_get_details($key)['key'];
    file_put_contents($publicPath, $public, LOCK_EX); chmod($publicPath, 0644);
    echo "Created release signing key outside deployment; keep _build/signing offline and backed up.\nPublic key SHA-256: " . hash('sha256', $public) . "\n";
    exit;
}
if ($action !== 'build') throw new RuntimeException('Use keygen or build.');
define('APP_ROOT', $root);
$CONFIG = [];
require $root . '/lib/update.php';
$version = json_decode(file_get_contents($root . '/version.json'), true, 8, JSON_THROW_ON_ERROR);
if (!preg_match('/\A\d+\.\d+\.\d+\z/', (string) ($version['version'] ?? ''))
    || ($version['schema'] ?? null) !== max(array_column(app_migrations(), 'id'))) throw new RuntimeException('Invalid release version or schema.');
$output = $argv[2] ?? $root . '/_build/bagheri-clinic-' . $version['version'] . '-' . date('Ymd-His') . '.zip';
if (file_exists($output)) throw new RuntimeException('Output already exists.');
$private = @file_get_contents($keyPath);
if (!$private || !is_file($publicPath)) throw new RuntimeException('Release signing key is missing. Run keygen once or set BAGHERI_SIGNING_KEY.');
$files = [];
foreach (['public_html', 'lib', 'content'] as $directory) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isLink()) throw new RuntimeException('Symlinks cannot be packaged.');
        if (!$file->isFile()) continue;
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        if (preg_match('#\Apublic_html/uploads?/#', $relative)) continue;
        if (!update_allowed_path($relative)) throw new RuntimeException('Unapproved deployment file: ' . $relative);
        if ($file->getExtension() === 'php') {
            $process = proc_open([PHP_BINARY, '-l', $file->getPathname()], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            fclose($pipes[0]); $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
            if (proc_close($process) !== 0) throw new RuntimeException('PHP lint failed: ' . $relative);
        }
        $files[$relative] = $file->getPathname();
    }
}
foreach (['version.json', 'config.sample.php', 'schema.sql', 'README.md', 'CHANGELOG.md', 'PROJECT_MAP.md', 'HOSTING-VERIFICATION.md', 'storage/.gitkeep', 'tools/cloudflare-worker-proxy.js'] as $relative) $files[$relative] = $root . '/' . $relative;
ksort($files);
$manifest = ['format' => 1, 'product' => 'bagheri-clinic', 'version' => $version['version'], 'min_version' => '1.0.0', 'php' => '8.1.0',
    'schema' => $version['schema'], 'migrations' => app_migrations(), 'files' => []];
foreach ($files as $relative => $file) $manifest['files'][$relative] = ['sha256' => hash_file('sha256', $file), 'size' => filesize($file)];
$bytes = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
if (!openssl_sign($bytes, $signature, $private, OPENSSL_ALGO_SHA256) || openssl_verify($bytes, $signature, file_get_contents($publicPath), OPENSSL_ALGO_SHA256) !== 1) throw new RuntimeException('Release signing failed or public/private keys differ.');
if (!is_dir(dirname($output))) mkdir(dirname($output), 0755, true);
$zip = new ZipArchive();
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException('Cannot create production ZIP.');
$zip->addFromString('manifest.json', $bytes); $zip->addFromString('manifest.sig', base64_encode($signature));
foreach ($files as $relative => $file) if (!$zip->addFile($file, $relative)) throw new RuntimeException('Could not add deployment file.');
foreach (array_merge(['manifest.json', 'manifest.sig'], array_keys($files)) as $relative) {
    $mode = str_starts_with($relative, 'public_html/') || $relative === 'lib/update-public.pem' ? 0644 : 0640;
    if (!$zip->setExternalAttributesName($relative, ZipArchive::OPSYS_UNIX, (0100000 | $mode) << 16)) throw new RuntimeException('Could not store Linux file permissions.');
}
if (!$zip->close()) throw new RuntimeException('ZIP could not be finalized.');
// Read back the finished ZIP with the same verifier used by the admin updater.
update_verify_archive($output, false);
file_put_contents($output . '.sha256', hash_file('sha256', $output) . '  ' . basename($output) . "\n");
echo "Signed production ZIP: $output\nSHA-256: " . hash_file('sha256', $output) . "\n";
