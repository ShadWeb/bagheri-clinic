<?php
declare(strict_types=1);
// CLI-only fixture builder. The real config/database/admin are never changed.
if (PHP_SAPI !== 'cli' || !getenv('BAGHERI_TEST_CONFIG')) exit(1);
require __DIR__ . '/../public_html/_core/bootstrap.php';
if (empty($CONFIG['test_mode']) || db_driver() !== 'sqlite') exit(1);
// Use the installer's exact DDL without rendering its page.
ob_start();
require __DIR__ . '/../public_html/install.php';
ob_end_clean();
foreach (install_ddl('sqlite') as $sql) db()->exec($sql);
install_seed_settings();
foreach (clinic_services() as $index => $service) {
    $stmt = db()->prepare('INSERT INTO services (title,duration_min,is_active,sort) VALUES (?,?,1,?)');
    $stmt->execute([$service['title'], $service['duration_min'], $index]);
}
$stmt = db()->prepare('INSERT INTO admins (username,password_hash) VALUES (?,?)');
$stmt->execute(['admin', password_hash((string) getenv('E2E_ADMIN_PASS'), PASSWORD_DEFAULT)]);
echo "Isolated SQLite fixture ready.\n";
