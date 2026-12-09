<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';

header('Cache-Control: public, max-age=60');
if (!db_ready()) {
    json_out(['ok' => false, 'error' => 'سرویس موقتاً در دسترس نیست.'], 503);
}
try {
    $rows = db()->query('SELECT id, title, duration_min FROM services WHERE is_active = 1 ORDER BY sort ASC, id ASC')->fetchAll();
} catch (Throwable $e) {
    app_log('error', 'services api failed', ['error' => $e->getMessage()]);
    json_out(['ok' => false, 'error' => 'خطا در دریافت خدمات.'], 500);
}
$services = array_map(static fn($row) => [
    'id'           => (int) $row['id'],
    'title'        => (string) $row['title'],
    'duration_min' => (int) $row['duration_min'],
], $rows);

json_out(['ok' => true, 'services' => $services]);
