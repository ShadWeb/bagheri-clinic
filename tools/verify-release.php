<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
define('APP_ROOT', dirname(__DIR__));
$CONFIG = [];
require APP_ROOT . '/lib/update.php';
$archive = $argv[1] ?? '';
if ($archive === '') throw new RuntimeException('Usage: php tools/verify-release.php PATH.zip');
$manifest = update_verify_archive($archive, false);
$digest = hash_file('sha256', $archive);
$checksum = trim(update_read($archive . '.sha256'));
if ($checksum !== $digest . '  ' . basename($archive)) throw new RuntimeException('ZIP transfer checksum mismatch.');
$zip = new ZipArchive();
if ($zip->open($archive, ZipArchive::RDONLY) !== true) throw new RuntimeException('Could not reopen release.');
try {
    foreach ($manifest['files'] as $path => $file) {
        $bytes = $zip->getFromName($path);
        if (!is_string($bytes) || preg_match('/-----BEGIN (?:RSA |EC |ENCRYPTED |OPENSSH )?PRIVATE KEY-----/', $bytes)) throw new RuntimeException('Private key or unreadable release file: ' . $path);
        $zip->getExternalAttributesName($path, $os, $attributes);
        $expected = str_starts_with($path, 'public_html/') || $path === 'lib/update-public.pem' ? 0644 : 0640;
        if ($os !== ZipArchive::OPSYS_UNIX || (($attributes >> 16) & 0177777) !== (0100000 | $expected)) throw new RuntimeException('Incorrect Linux ZIP permissions: ' . $path);
        if (!is_file(APP_ROOT . '/' . $path) || !hash_equals($file['sha256'], (string) hash_file('sha256', APP_ROOT . '/' . $path))) throw new RuntimeException('Release differs from reviewed source: ' . $path);
    }
    foreach (['public_html/robots.txt', 'public_html/sitemap.xml', 'content/clinic.json', 'config.sample.php'] as $path) {
        $bytes = $zip->getFromName($path);
        if (!is_string($bytes) || !str_contains($bytes, 'https://baghericlinic.com') || str_contains($bytes, 'bagheri-clinic.ir')) throw new RuntimeException('Production domain mismatch: ' . $path);
    }
    foreach (['public_html/.htaccess', 'public_html/_core/.htaccess', 'public_html/admin/.htaccess', 'public_html/install.php', 'lib/update-public.pem', 'storage/.gitkeep'] as $path) {
        if ($zip->locateName($path) === false) throw new RuntimeException('Deployment file missing: ' . $path);
    }
} finally { $zip->close(); }
echo 'PASS: RSA signature, ' . count($manifest['files']) . ' file hashes, source parity, Linux permissions, private-file exclusions and baghericlinic.com defaults.', PHP_EOL;
echo 'Version: ', $manifest['version'], '; schema: ', $manifest['schema'], PHP_EOL;
echo 'SHA-256: ', $digest, PHP_EOL;
