<?php
declare(strict_types=1);

function booking_day_only(): bool
{
    return setting('booking_mode', 'slots') === 'day';
}

// 24:00 is a reserved, non-bookable TIME sentinel for requests awaiting a call.
// It avoids a schema migration and cannot collide with a valid midnight slot.

function booking_day_available(string $date): bool
{
    [$allowed] = date_is_bookable($date);
    return $allowed && slots_for_date($date) !== [];
}

function clinic_tz(): DateTimeZone
{
    return new DateTimeZone('Asia/Tehran');
}

function schedule_day_request(int $id, string $time): bool
{
    $sqlite = db_driver() === 'sqlite';
    try {
        if ($sqlite) db()->exec('BEGIN IMMEDIATE');
        else { db()->beginTransaction(); db()->query("SELECT skey FROM settings WHERE skey = 'weekly_hours' FOR UPDATE")->fetchAll(); }
        $a = find_appointment($id);
        if (!$a || $a['status'] !== 'pending' || substr($a['slot_time'], 0, 5) !== '24:00'
            || !slot_is_available($a['slot_date'], $time, (int) $a['duration_min'], true)) {
            if ($sqlite) db()->exec('ROLLBACK'); else db()->rollBack();
            return false;
        }
        db()->prepare("UPDATE appointments SET slot_time = ?, active_flag = 1, status = 'confirmed' WHERE id = ?")->execute([$time, $id]);
        if ($sqlite) db()->exec('COMMIT'); else db()->commit();
        return true;
    } catch (Throwable $e) {
        try { if ($sqlite) db()->exec('ROLLBACK'); elseif (db()->inTransaction()) db()->rollBack(); } catch (Throwable $ignored) {}
        return false;
    }
}

function time_to_min(?string $time): ?int
{
    if (!is_string($time) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::00)?$/', en_digits($time), $m)) {
        return null;
    }
    return ((int) $m[1]) * 60 + (int) $m[2];
}

function min_to_time(int $minutes): string
{
    $minutes = max(0, $minutes);
    return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
}

function day_off_reason(string $date): ?string
{
    try {
        $stmt = db()->prepare('SELECT reason FROM days_off WHERE date = ?');
        $stmt->execute([$date]);
        $reason = $stmt->fetchColumn();
        if ($reason === false) {
            return null;
        }
        return $reason === '' ? 'تعطیل' : (string) $reason;
    } catch (Throwable $e) {
        throw $e;
    }
}

/**
 * Validate that a Gregorian date is inside the booking window and not a day off.
 * @return array{0:bool,1:string}
 */
function date_is_bookable(string $date, bool $isAdmin = false): array
{
    if (!valid_gregorian_date($date)) {
        return [false, 'تاریخ نامعتبر است.'];
    }
    $today = new DateTimeImmutable('now', clinic_tz());
    $target = new DateTimeImmutable($date . ' 00:00:00', clinic_tz());
    if (!$isAdmin && $date < $today->format('Y-m-d')) {
        return [false, 'رزرو برای تاریخ گذشته امکان‌پذیر نیست.'];
    }
    $max = max(1, (int) setting('max_days_ahead', 30));
    if (!$isAdmin && $date > $today->modify('+' . $max . ' days')->format('Y-m-d')) {
        return [false, 'حداکثر تا ' . fa_digits($max) . ' روز آینده می‌توانید نوبت بگیرید.'];
    }
    if (day_off_reason($date) !== null) {
        return [false, 'این روز تعطیل است.'];
    }
    return [true, ''];
}

/** Live appointments for a date, as [startMinute, endMinute] intervals. */
function booked_intervals(string $date): array
{
    $defaultDuration = max(10, (int) setting('slot_minutes', 30));
    try {
        $stmt = db()->prepare(
            'SELECT a.slot_time, COALESCE(s.duration_min, ?) AS duration_min
             FROM appointments a
             LEFT JOIN services s ON s.id = a.service_id
             WHERE a.slot_date = ? AND a.active_flag = 1'
        );
        $stmt->execute([$defaultDuration, $date]);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        app_log('error', 'booked_intervals failed', ['date' => $date, 'error' => $e->getMessage()]);
        throw $e;
    }
    $out = [];
    foreach ($rows as $row) {
        $start = time_to_min((string) $row['slot_time']);
        if ($start === null) {
            continue;
        }
        $len = max($defaultDuration, (int) $row['duration_min']);
        $out[] = [$start, $start + $len];
    }
    return $out;
}

/** Generate free slot start times (H:i) for a Gregorian date. */
function slot_ranges_for_date(string $date): array
{
    $target = new DateTimeImmutable($date . ' 00:00:00', clinic_tz());
    $weekday = (int) $target->format('w');
    $hours = weekly_hours_array();
    $ranges = $hours[$weekday] ?? $hours[(string) $weekday] ?? [];
    return is_array($ranges) ? $ranges : [];
}

/** Return whether a requested service fits the working day and every guard. */
function slot_is_available(string $date, string $time, int $duration, bool $isAdmin = false): bool
{
    [$allowed] = date_is_bookable($date, $isAdmin);
    if (!$allowed) {
        return false;
    }
    $startMinute = time_to_min($time);
    if ($startMinute === null) {
        return false;
    }
    $slotStep = max(10, (int) setting('slot_minutes', 30));
    $duration = max($slotStep, $duration);
    $breakStart = time_to_min((string) setting('break_start', ''));
    $breakEnd = time_to_min((string) setting('break_end', ''));
    $now = new DateTimeImmutable('now', clinic_tz());
    $nowMin = $date === $now->format('Y-m-d')
        ? ((int) $now->format('H')) * 60 + (int) $now->format('i')
        : -1;
    $lead = $isAdmin ? 0 : 15;
    if ($nowMin >= 0 && ($startMinute * 60) < ($nowMin * 60 + (int) $now->format('s') + $lead * 60)) {
        return false;
    }

    foreach (slot_ranges_for_date($date) as $range) {
        if (!is_array($range) || count($range) < 2) {
            continue;
        }
        $rangeStart = time_to_min((string) $range[0]);
        $rangeEnd = time_to_min((string) $range[1]);
        if ($rangeStart === null || $rangeEnd === null || $rangeEnd <= $rangeStart) {
            continue;
        }
        if ($startMinute < $rangeStart || $startMinute + $duration > $rangeEnd
            || (($startMinute - $rangeStart) % $slotStep) !== 0) {
            continue;
        }
        if ($breakStart !== null && $breakEnd !== null && $breakEnd > $breakStart
            && $startMinute < $breakEnd && $startMinute + $duration > $breakStart) {
            continue;
        }
        foreach (booked_intervals($date) as $interval) {
            if ($startMinute < $interval[1] && $startMinute + $duration > $interval[0]) {
                continue 2;
            }
        }
        return true;
    }
    return false;
}

function slots_for_date(string $date, bool $isAdmin = false, ?int $duration = null): array
{
    [$allowed] = date_is_bookable($date, $isAdmin);
    if (!$allowed) {
        return [];
    }

    $ranges = slot_ranges_for_date($date);
    if (!is_array($ranges) || $ranges === []) {
        return [];
    }

    $slot = max(10, (int) setting('slot_minutes', 30));
    $breakStart = time_to_min((string) setting('break_start', ''));
    $breakEnd = time_to_min((string) setting('break_end', ''));
    $busy = booked_intervals($date);
    $requiredDuration = max($slot, (int) ($duration ?? $slot));

    $now = new DateTimeImmutable('now', clinic_tz());
    $nowMin = ($date === $now->format('Y-m-d'))
        ? ((int) $now->format('H')) * 60 + (int) $now->format('i')
        : -1;
    $lead = $isAdmin ? 0 : 15;

    $free = [];
    foreach ($ranges as $range) {
        if (!is_array($range) || count($range) < 2) {
            continue;
        }
        $start = time_to_min((string) $range[0]);
        $end = time_to_min((string) $range[1]);
        if ($start === null || $end === null || $end <= $start) {
            continue;
        }
        for ($m = $start; $m + $requiredDuration <= $end; $m += $slot) {
            if ($breakStart !== null && $breakEnd !== null && $breakEnd > $breakStart
                && $m < $breakEnd && $m + $requiredDuration > $breakStart) {
                continue;
            }
            if ($nowMin >= 0 && ($m * 60) < ($nowMin * 60 + (int) $now->format('s') + $lead * 60)) {
                continue;
            }
            $overlaps = false;
            foreach ($busy as $interval) {
                if ($m < $interval[1] && $m + $requiredDuration > $interval[0]) {
                    $overlaps = true;
                    break;
                }
            }
            if (!$overlaps) {
                $free[] = min_to_time($m);
            }
        }
    }
    $free = array_values(array_unique($free));
    sort($free);
    return $free;
}

/** @return array{0:array,1:array} normalized data, errors */
function validate_booking(array $in, bool $isAdmin = false): array
{
    $errors = [];
    foreach (['name', 'phone', 'date', 'time', 'note', 'service_id'] as $field) {
        if (isset($in[$field]) && !is_string($in[$field]) && !is_int($in[$field])) {
            return [[], [$field => 'دادهٔ ارسالی معتبر نیست.']];
        }
    }
    $name = normalize_text((string) ($in['name'] ?? ''), 80);
    if (mb_strlen($name, 'UTF-8') < 2) {
        $errors['name'] = 'نام و نام خانوادگی را وارد کنید.';
    }

    $phone = normalize_phone((string) ($in['phone'] ?? ''));
    if (!is_valid_mobile($phone)) {
        $errors['phone'] = 'شماره موبایل باید با ۰۹ شروع شود و ۱۱ رقم باشد.';
    }

    $serviceId = (int) ($in['service_id'] ?? 0);
    $service = null;
    if ($serviceId <= 0) {
        $errors['service_id'] = 'نوع خدمت را انتخاب کنید.';
    } else {
        try {
            $stmt = db()->prepare('SELECT id, title, duration_min FROM services WHERE id = ? AND is_active = 1');
            $stmt->execute([$serviceId]);
            $service = $stmt->fetch() ?: null;
        } catch (Throwable $e) {
            $service = null;
        }
        if (!$service) {
            $errors['service_id'] = 'خدمت انتخاب‌شده معتبر نیست.';
        }
    }

    $date = en_digits(trim((string) ($in['date'] ?? '')));
    [$dateOk, $dateError] = date_is_bookable($date, $isAdmin);
    if (!$dateOk) {
        $errors['date'] = $dateError;
    }

    $time = en_digits(trim((string) ($in['time'] ?? '')));
    if (!$isAdmin && booking_day_only()) {
        $time = '';
        if ($dateOk && !booking_day_available($date)) $errors['date'] = 'این روز برای درخواست نوبت باز نیست.';
    } elseif (time_to_min($time) === null) {
        $errors['time'] = 'ساعت نوبت را انتخاب کنید.';
    }

    $note = normalize_text((string) ($in['note'] ?? ''), 500);

    return [[
        'name'    => $name,
        'phone'   => $phone,
        'service' => $service,
        'date'    => $date,
        'time'    => $time,
        'note'    => $note,
    ], $errors];
}

/**
 * Create an appointment inside a transaction, with slot re-check and DB-level
 * duplicate protection.
 *
 * @return array{ok:bool,code:int,errors?:array,appointment?:array}
 */
function create_appointment(array $in, string $source = 'online', string $status = 'pending', bool $isAdmin = false): array
{
    [$data, $errors] = validate_booking($in, $isAdmin);
    if ($errors) {
        return ['ok' => false, 'code' => 422, 'errors' => $errors];
    }

    $date = $data['date'];
    $time = $data['time'];
    $service = $data['service'];

    $sqlite = db_driver() === 'sqlite';
    try {
        if ($sqlite) {
            db()->exec('BEGIN IMMEDIATE');
        } else {
            db()->beginTransaction();
            // Lock an existing row before reading any appointments. Locking
            // only appointments cannot protect an empty day on all MySQL
            // isolation levels. All writes use this same single-clinic mutex.
            $lock = db()->prepare("SELECT skey FROM settings WHERE skey = 'weekly_hours' FOR UPDATE");
            $lock->execute();
            $lock->fetchAll();
        }

        // Re-check with the lock held: the slot may have been taken milliseconds ago.
        $dayRequest = !$isAdmin && booking_day_only();
        if ($dayRequest ? !booking_day_available($date) : !slot_is_available($date, $time, (int) ($service['duration_min'] ?? setting('slot_minutes', 30)), $isAdmin)) {
            if ($sqlite) {
                db()->exec('ROLLBACK');
            } else {
                db()->rollBack();
            }
            return ['ok' => false, 'code' => 409, 'errors' => [$dayRequest ? 'date' : 'time' => $dayRequest ? 'این روز دیگر برای درخواست باز نیست؛ روز دیگری انتخاب کنید.' : 'این ساعت همین الان رزرو شد. ساعت دیگری انتخاب کنید.']];
        }

        $stmt = db()->prepare(
            'INSERT INTO appointments
             (name, phone, service_id, slot_date, slot_time, note, status, active_flag, source, ip, created_at)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['name'],
            $data['phone'],
            (int) $service['id'],
            $date,
            $dayRequest ? '24:00' : $time,
            $data['note'] !== '' ? $data['note'] : null,
            !$dayRequest && in_array($status, ['pending', 'confirmed', 'done'], true) ? $status : 'pending',
            $dayRequest ? null : 1,
            $source,
            client_ip(),
            date('Y-m-d H:i:s'),
        ]);
        $id = (int) db()->lastInsertId();

        if ($sqlite) {
            db()->exec('COMMIT');
        } else {
            db()->commit();
        }
    } catch (PDOException $e) {
        try {
            if ($sqlite) {
                db()->exec('ROLLBACK');
            } elseif (db()->inTransaction()) {
                db()->rollBack();
            }
        } catch (Throwable $ignored) {
        }
        $isDuplicate = $e->getCode() === '23000'
            || stripos($e->getMessage(), 'UNIQUE') !== false
            || stripos($e->getMessage(), 'Duplicate') !== false;
        app_log($isDuplicate ? 'info' : 'error', 'appointment insert failed', [
            'duplicate' => $isDuplicate,
            'error'     => $e->getMessage(),
            'date'      => $date,
            'time'      => $time,
        ]);
        if ($isDuplicate) {
            return ['ok' => false, 'code' => 409, 'errors' => ['time' => 'این ساعت همین الان رزرو شد. ساعت دیگری انتخاب کنید.']];
        }
        return ['ok' => false, 'code' => 500, 'errors' => ['general' => 'خطا در ثبت نوبت. لطفاً دوباره تلاش کنید.']];
    } catch (Throwable $e) {
        try {
            if ($sqlite) {
                db()->exec('ROLLBACK');
            } elseif (db()->inTransaction()) {
                db()->rollBack();
            }
        } catch (Throwable $ignored) {
        }
        app_log('error', 'appointment create failed', ['error' => $e->getMessage()]);
        return ['ok' => false, 'code' => 500, 'errors' => ['general' => 'خطا در ثبت نوبت. لطفاً دوباره تلاش کنید.']];
    }

    $appointment = find_appointment($id);
    if ($appointment) {
        notify_new_appointment($appointment);
    }
    return ['ok' => true, 'code' => 201, 'appointment' => $appointment ?: ['id' => $id]];
}

function find_appointment(int $id): ?array
{
    try {
        $stmt = db()->prepare(
            'SELECT a.*, s.title AS service_title, COALESCE(s.duration_min, ?) AS duration_min
             FROM appointments a LEFT JOIN services s ON s.id = a.service_id
             WHERE a.id = ?'
        );
        $stmt->execute([max(10, (int) setting('slot_minutes', 30)), $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** Use the same clinic mutex for reactivations as for new appointments. */
function change_appointment_status(int $id, string $status): bool
{
    $sqlite = db_driver() === 'sqlite';
    try {
        if ($sqlite) db()->exec('BEGIN IMMEDIATE');
        else {
            db()->beginTransaction();
            db()->query("SELECT skey FROM settings WHERE skey = 'weekly_hours' FOR UPDATE")->fetchAll();
        }
        $appointment = find_appointment($id);
        if (!$appointment) throw new RuntimeException('Appointment not found');
        if (substr($appointment['slot_time'], 0, 5) === '24:00' && in_array($status, ['confirmed', 'done'], true)) {
            if ($sqlite) db()->exec('ROLLBACK'); else db()->rollBack();
            return false;
        }
        if ($status !== 'cancelled' && substr($appointment['slot_time'], 0, 5) !== '24:00' && empty($appointment['active_flag'])
            && !slot_is_available($appointment['slot_date'], substr($appointment['slot_time'], 0, 5), (int) $appointment['duration_min'], true)) {
            if ($sqlite) db()->exec('ROLLBACK'); else db()->rollBack();
            return false;
        }
        $stmt = db()->prepare('UPDATE appointments SET status = ?, active_flag = ? WHERE id = ?');
        $stmt->execute([$status, $status === 'cancelled' || substr($appointment['slot_time'], 0, 5) === '24:00' ? null : 1, $id]);
        if ($sqlite) db()->exec('COMMIT'); else db()->commit();
        return true;
    } catch (Throwable $e) {
        try { if ($sqlite) db()->exec('ROLLBACK'); elseif (db()->inTransaction()) db()->rollBack(); } catch (Throwable $ignored) { }
        throw $e;
    }
}

function appointment_status_fa(string $status): string
{
    return match ($status) {
        'confirmed' => 'تأییدشده',
        'cancelled' => 'لغوشده',
        'done'      => 'انجام‌شده',
        default     => 'در انتظار تأیید',
    };
}

/** Public confirmation payload. */
function appointment_public_summary(array $appointment): array
{
    $date = (string) ($appointment['slot_date'] ?? '');
    $time = substr((string) ($appointment['slot_time'] ?? ''), 0, 5);
    return [
        'id'           => (int) ($appointment['id'] ?? 0),
        'name'         => (string) ($appointment['name'] ?? ''),
        'service'      => (string) ($appointment['service_title'] ?? ''),
        'date'         => $date,
        'date_fa'      => $date !== '' ? fa_date($date, true) : '',
        'time'         => $time === '24:00' ? '' : $time,
        'day_request'  => $time === '24:00',
        'time_fa'      => $time === '24:00' ? 'هماهنگی تلفنی توسط منشی' : fa_digits($time),
        'weekday_fa'   => $date !== '' ? fa_weekday((int) (new DateTimeImmutable($date . ' 12:00:00', clinic_tz()))->format('w')) : '',
        'duration_min' => (int) ($appointment['duration_min'] ?? 0),
        'status'       => (string) ($appointment['status'] ?? 'pending'),
        'status_fa'    => appointment_status_fa((string) ($appointment['status'] ?? 'pending')),
    ];
}

/**
 * Notification hook. Intentionally logs only for now; wire an SMS provider here.
 */
function notify_new_appointment(array $appointment): void
{
    app_log('info', 'new appointment', [
        'id'         => $appointment['id'] ?? null,
        'status'     => $appointment['status'] ?? null,
        'source'     => $appointment['source'] ?? null,
    ]);
}
