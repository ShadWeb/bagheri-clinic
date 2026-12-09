<?php
declare(strict_types=1);
require __DIR__ . '/../public_html/_core/bootstrap.php';
$date = (new DateTimeImmutable('today', clinic_tz()))->modify('+1 day');
$dates = [];
for ($i = 0; $i < 28; $i++, $date = $date->modify('+1 day')) {
    $iso = $date->format('Y-m-d');
    if (slots_for_date($iso, false, 60) && count($dates) < 2) $dates[] = $iso;
    if (!slot_ranges_for_date($iso)) $closed = $iso;
}
echo json_encode(['booking' => $dates[0], 'manual' => $dates[1], 'closed' => $closed ?? '']);
