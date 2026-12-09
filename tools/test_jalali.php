<?php
declare(strict_types=1);
require __DIR__ . '/../public_html/_core/bootstrap.php';

$samples = [];
$count = 0;
for ($jy = 1300; $jy <= 1500; $jy++) {
    for ($jm = 1; $jm <= 12; $jm++) {
        $length = jalali_month_days($jy, $jm);
        for ($jd = 1; $jd <= $length; $jd++) {
            $g = jalali_to_gregorian($jy, $jm, $jd);
            if (gregorian_to_jalali(...$g) !== [$jy, $jm, $jd]) {
                throw new RuntimeException("Round trip failed at $jy/$jm/$jd");
            }
            if ($jd === 1 || $jd === $length) $samples[] = [[$jy, $jm, $jd], $g];
            $count++;
        }
    }
}
foreach ([[1399,12,30,2021,3,20], [1400,1,1,2021,3,21], [1403,12,30,2025,3,20], [1404,1,1,2025,3,21], [1405,9,18,2026,12,9]] as $known) {
    if (jalali_to_gregorian(...array_slice($known, 0, 3)) !== array_slice($known, 3)) throw new RuntimeException('Known date mismatch');
}
if (valid_jalali_date(1404,12,30) || !valid_jalali_date(1403,12,30)
    || jalali_string_to_gregorian('۱۴۰۳/۱۲/۳۰') !== '2025-03-20'
    || jalali_string_to_gregorian('۱۴۰۴/۱۲/۳۰') !== null) throw new RuntimeException('Esfand validation failed');
if (in_array('--samples', $argv, true)) {
    echo json_encode($samples, JSON_UNESCAPED_UNICODE);
} else {
    echo "PASS: $count Jalali dates (1300–1500), known Nowruz/Esfand edges and Persian input.\n";
}
