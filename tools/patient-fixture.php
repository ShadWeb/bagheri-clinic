<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !getenv('BAGHERI_TEST_CONFIG')) exit(1);
require __DIR__ . '/../public_html/_core/bootstrap.php';
if (empty($CONFIG['test_mode']) || db_driver() !== 'sqlite') exit(1);
$action = $argv[1] ?? 'info';
$storage = $CONFIG['storage_path'];
if ($action === 'setup') {
    $CONFIG = array_replace($CONFIG, ['otp_enabled' => true, 'otp_required' => true, 'otp_api_base' => 'http://127.0.0.1:8012/api', 'otp_timeout' => 3]);
    file_put_contents(getenv('BAGHERI_TEST_CONFIG'), '<?php return ' . var_export($CONFIG, true) . ';');
    setting_set('otp_required', '1');
    setting_set('weekly_hours', json_encode(array_fill(0, 7, [['09:00', '18:00']])));
    setting_set('slot_minutes', '30'); setting_set('break_start', ''); setting_set('break_end', '');
    $future = date('Y-m-d', strtotime('+10 days'));
    $past = date('Y-m-d', strtotime('-10 days'));
    $ids = [];
    $insert = db()->prepare('INSERT INTO appointments (name,phone,service_id,slot_date,slot_time,status,active_flag,source,created_at) VALUES (?,?,1,?,?,?,?,?,?)');
    foreach ([['pending','09:00','09121111111'], ['confirmed','10:00','09121111111'], ['done','11:00','09121111111'], ['cancelled','12:00','09121111111'], ['past','09:00','09121111111'], ['other','13:00','09122222222']] as [$status, $time, $phone]) {
        $insert->execute(['بیمار آزمایشی', $phone, $status === 'past' ? $past : $future, $time, in_array($status, ['past','other'], true) ? 'pending' : $status, $status === 'cancelled' ? null : 1, 'online', date('Y-m-d H:i:s')]);
        $ids[$status] = (int) db()->lastInsertId();
    }
    $fixture = ['ids' => $ids, 'date' => $future, 'date_fa' => jalali_input_value($future), 'mobile' => '09121111111', 'other_mobile' => '09122222222'];
    file_put_contents($storage . '/patient-fixture.json', json_encode($fixture, JSON_UNESCAPED_UNICODE));
    echo "Patient fixture ready; OTP required and local provider configured.\n";
} elseif ($action === 'mock') {
    file_put_contents($storage . '/otp-mock-mode', $argv[2] ?? '');
} elseif ($action === 'limits') {
    foreach (glob($storage . '/ratelimit/*.json') ?: [] as $file) unlink($file);
} elseif ($action === 'age-otp') {
    if (!preg_match('/\A[A-Za-z0-9,-]+\z/', $argv[2] ?? '')) exit(1);
    session_save_path($storage . '/sessions');
    session_id($argv[2]);
    session_start();
    if (!isset($_SESSION['otp_pending']['sent_at'])) exit(1);
    $_SESSION['otp_pending']['sent_at'] -= (int) ($argv[3] ?? 61);
    session_write_close();
} elseif ($action === 'dashboard-fail') {
    db()->exec('ALTER TABLE appointments RENAME TO appointments_unavailable');
} elseif ($action === 'dashboard-restore') {
    db()->exec('ALTER TABLE appointments_unavailable RENAME TO appointments');
} elseif ($action === 'history') {
    $insert = db()->prepare("INSERT INTO appointments (name,phone,service_id,slot_date,slot_time,status,active_flag,source,created_at) VALUES ('تست تاریخچه',?,1,?,'08:00','cancelled',NULL,'online',?)");
    for ($day = 20; $day < 43; $day++) $insert->execute(['09123333333', date('Y-m-d', strtotime('-' . $day . ' days')), date('Y-m-d H:i:s')]);
} elseif ($action === 'history-clear') {
    db()->exec("DELETE FROM appointments WHERE name='تست تاریخچه'");
} elseif ($action === 'info') {
    echo file_get_contents($storage . '/patient-fixture.json');
} else { exit(1); }
