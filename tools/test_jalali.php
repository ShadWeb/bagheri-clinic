<?php
require __DIR__ . '/../public_html/_core/bootstrap.php';
var_dump(gregorian_to_jalali(2026, 12, 9));
var_dump(jalali_to_gregorian(1405, 9, 18));
echo fa_date('2026-12-09', true), PHP_EOL;
echo 'esfand1403=', jalali_month_days(1403, 12), ' esfand1404=', jalali_month_days(1404, 12), PHP_EOL;
$bad = 0;
$d = new DateTime('2020-01-01');
$end = new DateTime('2030-12-31');
while ($d <= $end) {
    [$jy, $jm, $jd] = gregorian_to_jalali((int) $d->format('Y'), (int) $d->format('n'), (int) $d->format('j'));
    [$gy, $gm, $gd] = jalali_to_gregorian($jy, $jm, $jd);
    if ($gy !== (int) $d->format('Y') || $gm !== (int) $d->format('n') || $gd !== (int) $d->format('j')) {
        $bad++;
        if ($bad < 6) {
            echo 'BAD ', $d->format('Y-m-d'), ' -> ', "$jy-$jm-$jd", ' -> ', "$gy-$gm-$gd", PHP_EOL;
        }
    }
    $d->modify('+1 day');
}
echo 'mismatches=', $bad, PHP_EOL;
