<?php
declare(strict_types=1);

/**
 * Jalali (Solar Hijri) <-> Gregorian conversion.
 * Algorithm: the well-known jalaali-js approach (MIT), implemented in PHP.
 */

function jdiv(int $a, int $b): int
{
    return intdiv($a, $b);
}

function gregorian_to_jalali(int $gy, int $gm, int $gd): array
{
    $gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666
        + (365 * $gy)
        + jdiv($gy2 + 3, 4)
        - jdiv($gy2 + 99, 100)
        + jdiv($gy2 + 399, 400)
        + $gd
        + $gDaysInMonth[$gm - 1];
    $jy = -1595 + (33 * jdiv($days, 12053));
    $days %= 12053;
    $jy += 4 * jdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += jdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        $jm = 1 + jdiv($days, 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + jdiv($days - 186, 30);
        $jd = 1 + (($days - 186) % 30);
    }
    return [$jy, $jm, $jd];
}

function jalali_to_gregorian(int $jy, int $jm, int $jd): array
{
    $jy += 1595;
    $days = -355668
        + (365 * $jy)
        + (jdiv($jy, 33) * 8)
        + jdiv(($jy % 33) + 3, 4)
        + $jd
        + (($jm < 7) ? (($jm - 1) * 31) : ((($jm - 7) * 30) + 186));
    $gy = 400 * jdiv($days, 146097);
    $days %= 146097;
    if ($days > 36524) {
        $gy += 100 * jdiv(--$days, 36524);
        $days %= 36524;
        if ($days >= 365) {
            $days++;
        }
    }
    $gy += 4 * jdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $gy += jdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    $gd = $days + 1;
    $leap = (($gy % 4 === 0 && $gy % 100 !== 0) || ($gy % 400 === 0));
    $monthDays = [0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    $gm = 0;
    while ($gm < 13 && $gd > $monthDays[$gm]) {
        $gd -= $monthDays[$gm];
        $gm++;
    }
    return [$gy, $gm, $gd];
}

function jalali_month_name(int $month): string
{
    $names = [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر',
        5 => 'مرداد', 6 => 'شهریور', 7 => 'مهر', 8 => 'آبان',
        9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند',
    ];
    return $names[$month] ?? '';
}

function jalali_month_days(int $jy, int $jm): int
{
    if ($jm <= 6) {
        return 31;
    }
    if ($jm <= 11) {
        return 30;
    }
    // Esfand: 30 days if the Jalali year is leap. Converting 12/30 must stay in
    // the same Jalali year for the day to exist.
    [$gy, $gm, $gd] = jalali_to_gregorian($jy, 12, 30);
    [$jyTest, $jmTest, $jdTest] = gregorian_to_jalali($gy, $gm, $gd);
    return ($jyTest === $jy && $jmTest === 12 && $jdTest === 30) ? 30 : 29;
}

function fa_weekday(int $weekday): string
{
    $names = [
        0 => 'یکشنبه', 1 => 'دوشنبه', 2 => 'سه‌شنبه', 3 => 'چهارشنبه',
        4 => 'پنجشنبه', 5 => 'جمعه', 6 => 'شنبه',
    ];
    return $names[$weekday] ?? '';
}

/** Format a Gregorian Y-m-d string as Persian, e.g. ۱۸ آذر ۱۴۰۵. */
function fa_date(string $date, bool $withWeekday = false): string
{
    if (!valid_gregorian_date($date)) {
        return $date;
    }
    $dt = new DateTimeImmutable($date . ' 12:00:00', new DateTimeZone('Asia/Tehran'));
    [$jy, $jm, $jd] = gregorian_to_jalali((int) $dt->format('Y'), (int) $dt->format('n'), (int) $dt->format('j'));
    $out = fa_digits($jd) . ' ' . jalali_month_name($jm) . ' ' . fa_digits($jy);
    if ($withWeekday) {
        $out = fa_weekday((int) $dt->format('w')) . '، ' . $out;
    }
    return $out;
}

/** Validate a Gregorian Y-m-d string. */
function valid_gregorian_date(string $date): bool
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

function valid_jalali_date(int $jy, int $jm, int $jd): bool
{
    if ($jy < 1300 || $jy > 1500 || $jm < 1 || $jm > 12 || $jd < 1) {
        return false;
    }
    return $jd <= jalali_month_days($jy, $jm);
}

/** Parse a human Jalali date such as ۱۴۰۵/۰۹/۱۸ or 1405-09-18. */
function jalali_string_to_gregorian(string $value): ?string
{
    $value = trim(en_digits($value));
    if (!preg_match('/^(\d{4})\s*[\/-]\s*(\d{1,2})\s*[\/-]\s*(\d{1,2})$/', $value, $m)) {
        return null;
    }
    $jy = (int) $m[1];
    $jm = (int) $m[2];
    $jd = (int) $m[3];
    if (!valid_jalali_date($jy, $jm, $jd)) {
        return null;
    }
    [$gy, $gm, $gd] = jalali_to_gregorian($jy, $jm, $jd);
    return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
}

function jalali_input_value(string $date): string
{
    if (!valid_gregorian_date($date)) return '';
    [$gy, $gm, $gd] = array_map('intval', explode('-', $date));
    [$jy, $jm, $jd] = gregorian_to_jalali($gy, $gm, $gd);
    return fa_digits(sprintf('%04d/%02d/%02d', $jy, $jm, $jd));
}

function fa_datetime(?string $value): string
{
    if (!$value) {
        return '';
    }
    try {
        $dt = new DateTimeImmutable($value, new DateTimeZone('Asia/Tehran'));
        $date = $dt->format('Y-m-d');
        return fa_date($date) . '، ' . fa_digits($dt->format('H:i'));
    } catch (Throwable $e) {
        return '';
    }
}

function today_jalali(): array
{
    return gregorian_to_jalali((int) date('Y'), (int) date('n'), (int) date('j'));
}
