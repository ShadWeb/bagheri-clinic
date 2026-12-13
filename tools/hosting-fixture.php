<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !getenv('BAGHERI_LINUX_TEST_ROOT')) exit(1);
$run = rtrim(getenv('BAGHERI_LINUX_TEST_ROOT'), '/');
$control = $run . '/fixture-control.json';
$pdo = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (($argv[1] ?? '') === 'cleanup') {
    $fixture = json_decode(file_get_contents($control), true, 16, JSON_THROW_ON_ERROR);
    foreach ($fixture['databases'] as $name) {
        if (!preg_match('/\Abagheri_test_[a-f0-9]+\z/', $name)) throw new RuntimeException('Invalid fixture name.');
        $pdo->exec('DROP DATABASE IF EXISTS `' . $name . '`');
    }
    $pdo->exec('DROP USER IF EXISTS ' . $pdo->quote($fixture['user']) . "@'127.0.0.1'");
    echo 'Cleaned dedicated hosting test databases and user.', PHP_EOL;
    exit;
}
if (is_file($control)) throw new RuntimeException('Hosting fixture already exists.');
$user = 'bagheri_test_' . bin2hex(random_bytes(6)); $password = bin2hex(random_bytes(24));
$databases = ['bagheri_test_' . bin2hex(random_bytes(8)), 'bagheri_test_' . bin2hex(random_bytes(8))];
file_put_contents($control, json_encode(['user' => $user, 'databases' => $databases], JSON_THROW_ON_ERROR)); chmod($control, 0600);
$pdo->exec('CREATE USER ' . $pdo->quote($user) . "@'127.0.0.1' IDENTIFIED BY " . $pdo->quote($password));
foreach ($databases as $name) {
    $pdo->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,DROP,ALTER,INDEX,REFERENCES ON `' . $name . '`.* TO ' . $pdo->quote($user) . "@'127.0.0.1'");
}
$mysql = ['host' => '127.0.0.1', 'port' => 3306, 'db' => $databases[0], 'user' => $user, 'pass' => $password, 'charset' => 'utf8mb4'];
$save = static function (string $file, array $data): void { file_put_contents($file, '<?php return ' . var_export($data, true) . ';'); chmod($file, 0600); };
$save($run . '/mysql-updater.php', ['driver' => 'mysql', 'mysql' => $mysql, 'test_mode' => true]);
$mysql['db'] = $databases[1];
$save($run . '/hosting.php', ['site' => $run . '/site', 'base_url' => 'http://127.0.0.1:18080', 'mysql' => $mysql, 'token' => bin2hex(random_bytes(32))]);
echo 'Provisioned two dedicated databases with a user limited to table operations.', PHP_EOL;
