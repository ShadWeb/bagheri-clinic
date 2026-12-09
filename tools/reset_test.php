<?php
declare(strict_types=1);
require __DIR__ . '/../public_html/_core/bootstrap.php';

// Local test helper: restore deterministic booking settings and remove only the
// rows created by tools/e2e.ps1.
$clinic = clinic_data();
setting_set('weekly_hours', json_encode($clinic['weekly_hours'] ?? [], JSON_UNESCAPED_UNICODE));
setting_set('slot_minutes', (string) ($clinic['slot_minutes'] ?? 30));
setting_set('break_start', (string) ($clinic['break_start'] ?? ''));
setting_set('break_end', (string) ($clinic['break_end'] ?? ''));
setting_set('max_days_ahead', (string) ($clinic['max_days_ahead'] ?? 30));

$deleted = db()->exec("DELETE FROM appointments WHERE name = 'تست خودکار'");
echo 'test_appointments_deleted=' . $deleted . PHP_EOL;
