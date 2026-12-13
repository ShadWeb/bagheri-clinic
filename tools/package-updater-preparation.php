<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
$version = json_decode(file_get_contents($root . '/version.json'), true, 8, JSON_THROW_ON_ERROR)['version'];
$output = $root . '/releases/bagheri-clinic-updater-preparation-' . $version . '.zip';
if (file_exists($output)) throw new RuntimeException('Output exists.');
$paths = ['lib/update.php', 'lib/maintenance.php', 'public_html/admin/login.php', 'public_html/admin/updates.php', 'public_html/assets/js/updates.js', 'public_html/assets/css/admin.css'];
$zip = new ZipArchive();
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException('Cannot create preparation ZIP.');
$manifest = ['version' => $version, 'purpose' => 'File Manager preparation before signed upgrade; extract above public_html', 'files' => []];
foreach ($paths as $path) {
    if (!$zip->addFile($root . '/' . $path, $path)) throw new RuntimeException('Could not add file.');
    $zip->setExternalAttributesName($path, ZipArchive::OPSYS_UNIX, (0100000 | (str_starts_with($path, 'public_html/') ? 0644 : 0640)) << 16);
    $manifest['files'][$path] = hash_file('sha256', $root . '/' . $path);
}
if (!$zip->close()) throw new RuntimeException('Cannot finalize preparation ZIP.');
file_put_contents($root . '/releases/updater-preparation-' . $version . '.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
file_put_contents($output . '.sha256', hash_file('sha256', $output) . '  ' . basename($output) . "\n");
echo 'Preparation ZIP: ' . $output . PHP_EOL;
