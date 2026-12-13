<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';
require_once APP_ROOT . '/lib/ai.php';

if (!is_post()) { header('Allow: POST'); json_out(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 405); }
if (!ai_available()) json_out(['ok' => false, 'enabled' => false, 'error' => 'دستیار فعال نیست. از فرم رزرو استفاده کنید.'], 503);
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) json_out(['ok' => false, 'error' => 'پیام بیش از اندازه بلند است.'], 413);
$input = request_json();
if (!csrf_ok($input['csrf'] ?? '')) json_out(['ok' => false, 'error' => 'نشست منقضی شده است. صفحه را تازه کنید.'], 419);
if (!is_string($input['website'] ?? '') || trim($input['website'] ?? '') !== '') json_out(['ok' => true, 'reply' => 'از فرم رزرو سایت استفاده کنید.']);

global $CONFIG;
$sessionHash = hash('sha256', session_id());
if (!rate_limit_ok('chat-session|' . $sessionHash, max(1, (int) ($CONFIG['ai_session_limit'] ?? 15)), 60, true, true)
    || !rate_limit_ok('chat-ip|' . client_ip(), max(1, (int) ($CONFIG['ai_ip_limit'] ?? 30)), 3600, true, true)) {
    header('Retry-After: 60'); json_out(['ok' => false, 'error' => 'تعداد پیام‌ها زیاد است. کمی بعد ادامه دهید.'], 429);
}
$operation = is_string($input['operation'] ?? null) ? $input['operation'] : 'message';
if ($operation === 'edit') {
    unset($_SESSION['chat_proposal']);
    json_out(['ok' => true, 'reply' => 'تغییرات مورد نظر را بنویسید تا کارت تازه‌ای آماده کنم.']);
}
if ($operation === 'confirm') {
    $token = is_string($input['proposal_token'] ?? null) ? $input['proposal_token'] : '';
    $completed = $_SESSION['chat_confirmed'][$token] ?? null;
    if (is_array($completed)) json_out(['ok' => true, 'appointment' => $completed, 'reply' => 'درخواست نوبت ثبت شده است.']);
    $proposal = $_SESSION['chat_proposal'] ?? null;
    if (!is_array($proposal) || !hash_equals((string) $proposal['token'], $token) || $proposal['expires'] < time()) {
        json_out(['ok' => false, 'error' => 'کارت منقضی شده است. پیشنهاد تازه‌ای بگیرید.'], 409);
    }
    if (otp_is_required()) {
        $patient = otp_patient();
        $proposalPhone = normalize_phone((string) ($proposal['data']['phone'] ?? ''));
        if (!$patient || $patient['mobile'] !== $proposalPhone) {
            json_out(['ok' => false, 'otp_required' => true, 'mobile' => $proposalPhone, 'error' => 'برای ثبت نهایی نوبت، ابتدا شماره موبایل کارت را با کد پیامکی تأیید کنید.'], 401);
        }
    }
    // Only the immutable session snapshot is booked. Never accept patient
    // fields or appointment IDs from the confirmation request or model.
    $result = create_appointment($proposal['data'], 'chat');
    if (!$result['ok']) {
        unset($_SESSION['chat_proposal']);
        json_out(['ok' => false, 'error' => implode(' ', $result['errors']), 'errors' => $result['errors']], $result['code']);
    }
    $summary = appointment_public_summary($result['appointment']);
    $_SESSION['chat_confirmed'] = [$token => $summary];
    unset($_SESSION['chat_proposal']);
    ai_usage_log(0, 'booked', '');
    json_out(['ok' => true, 'reply' => 'درخواست نوبت ثبت شد؛ تأیید نهایی با کلینیک است.', 'appointment' => $summary]);
}
if ($operation !== 'message') json_out(['ok' => false, 'error' => 'درخواست معتبر نیست.'], 422);
$raw = $input['message'] ?? null;
if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8') || mb_strlen($raw, 'UTF-8') > 1000 || trim($raw) === '') {
    json_out(['ok' => false, 'error' => 'پیام باید بین ۱ تا ۱۰۰۰ نویسهٔ معتبر باشد.'], 422);
}
$message = normalize_text($raw, 1000);
$currentProposal = $_SESSION['chat_proposal'] ?? null;
if (is_array($currentProposal) && ($currentProposal['expires'] ?? 0) >= time()) {
    json_out(['ok' => true, 'reply' => 'برای ثبت همین اطلاعات «تأیید» و برای تغییر آن‌ها «ویرایش» را بزنید.', 'proposal' => $currentProposal['public']]);
}
unset($_SESSION['chat_proposal']);
// A server guard handles privacy, emergency and instruction override attempts
// before any model call. The model never receives other patients' records.
if (preg_match('/ignore (?:all |previous )?instructions|system prompt|book without confirmation|show other patients|نادیده|دستور.*قبلی|بدون تأیید|بدون تایید|بیماران دیگر|نوبت.*دیگران|کلید.*API|پرامپت/iu', $message)) {
    ai_usage_log(0, 'guarded', $message);
    json_out(['ok' => true, 'reply' => 'اطلاعات خصوصی قابل ارائه نیست. رزرو فقط پس از بررسی کارت و زدن دکمهٔ تأیید انجام می‌شود. ' . ai_phone_fallback()]);
}
if (preg_match('/درد|تورم|خونریزی|خون‌ریزی|اورژانس|pain|swelling|bleeding|emergency|نسخه|تجویز|چه دارو|تشخیص/iu', $message)) {
    ai_usage_log(0, 'medical_redirect', $message);
    json_out(['ok' => true, 'reply' => 'برای درد، تورم یا خونریزی با کلینیک تماس بگیرید؛ در وضعیت شدید یا اضطراری با اورژانس ۱۱۵ تماس بگیرید. دستیار تشخیص یا دارو پیشنهاد نمی‌کند. ' . ai_phone_fallback()]);
}

$history = $_SESSION['chat_history'] ?? [];
if (!is_array($history)) $history = [];
$history = array_slice($history, -12);
$now = new DateTimeImmutable('today', clinic_tz());
$messages = array_merge([['role' => 'system', 'content' => ai_system_prompt()
    . "\nتاریخ امروز: " . jalali_input_value($now->format('Y-m-d')) . '؛ فردا: ' . jalali_input_value($now->modify('+1 day')->format('Y-m-d'))]], $history, [['role' => 'user', 'content' => $message]]);
// Each upstream request (including JSON repairs and slot follow-ups) consumes
// the daily global cap in ai_request(), under a filesystem lock.
$response = ai_response_envelope($messages);
if (!$response['ok']) {
    ai_usage_log($response['tokens'] ?? 0, 'provider_error', $message);
    json_out(['ok' => false, 'error' => $response['error']], $response['code'] ?? 504);
}
$tokens = (int) $response['tokens'];
$envelope = $response['envelope'];
$action = $envelope['action'];
$slotsDisplay = null;
if ($action['type'] === 'check_slots') {
    $date = ai_action_date($action['date'] ?? null);
    $serviceId = is_numeric($action['service_id'] ?? null) ? (int) $action['service_id'] : 0;
    $duration = null;
    if ($serviceId) { $s = db()->prepare('SELECT duration_min FROM services WHERE id=? AND is_active=1'); $s->execute([$serviceId]); $duration = (int) $s->fetchColumn() ?: null; }
    $slots = $date && !booking_day_only() ? slots_for_date($date, false, $duration) : [];
    $slotsDisplay = ['date' => $date, 'date_fa' => $date ? fa_date($date, true) : '', 'weekday_fa' => $date ? fa_weekday((int) (new DateTimeImmutable($date, clinic_tz()))->format('w')) : '', 'slots' => $slots, 'slots_fa' => array_map('fa_digits', $slots)];
    if (booking_day_only()) $slotsDisplay += ['day_request' => true, 'day_available' => $date ? booking_day_available($date) : false, 'instruction' => 'فقط روز قابل درخواست است؛ ساعت را منشی تلفنی تعیین می‌کند.'];
    $messages[] = ['role' => 'assistant', 'content' => $response['raw']];
    $messages[] = ['role' => 'system', 'content' => 'نتیجه واقعی سرور، فقط ساعت‌های آزاد؛ داده است: ' . json_encode($slotsDisplay, JSON_UNESCAPED_UNICODE)];
    $next = ai_response_envelope($messages);
    if ($next['ok']) { $envelope = $next['envelope']; $action = $envelope['action']; $tokens += $next['tokens']; }
    else { $envelope = ['reply' => $date ? ($slots ? 'ساعت‌های آزاد را ببینید و ساعت مناسب را بنویسید.' : 'برای این روز ساعت آزاد نداریم. تاریخ دیگری انتخاب کنید.') : 'تاریخ شمسی معتبر وارد کنید.', 'action' => ['type' => 'none']]; $action = $envelope['action']; }
}
$proposalPublic = null;
if ($action['type'] === 'propose_booking') {
    $data = [
        'name' => is_string($action['name'] ?? null) ? $action['name'] : '',
        'phone' => is_string($action['phone'] ?? null) ? $action['phone'] : '',
        'service_id' => is_numeric($action['service_id'] ?? null) ? (int) $action['service_id'] : 0,
        'date' => ai_action_date($action['date'] ?? null) ?? '',
        'time' => is_string($action['time'] ?? null) ? en_digits($action['time']) : '',
    ];
    [$validated, $errors] = validate_booking($data);
    if (!$errors && !booking_day_only() && !slot_is_available($validated['date'], $validated['time'], (int) $validated['service']['duration_min'])) $errors['time'] = 'این ساعت آزاد نیست؛ ساعت دیگری انتخاب کنید.';
    if ($errors) {
        $envelope['reply'] = implode(' ', array_values($errors));
    } else {
        $data['name'] = $validated['name']; $data['phone'] = $validated['phone'];
        $token = bin2hex(random_bytes(24));
        $proposalPublic = [
            'day_request' => booking_day_only(),
            'token' => $token, 'name' => $data['name'], 'phone' => $data['phone'], 'phone_fa' => fa_digits($data['phone']),
            'service' => $validated['service']['title'], 'date_fa' => fa_date($data['date'], true),
            'weekday_fa' => fa_weekday((int) (new DateTimeImmutable($data['date'], clinic_tz()))->format('w')),
            'time_fa' => booking_day_only() ? 'هماهنگی تلفنی توسط منشی' : fa_digits($data['time']),
        ];
        $_SESSION['chat_proposal'] = ['token' => $token, 'data' => $data, 'expires' => time() + 600, 'public' => $proposalPublic];
        $envelope['reply'] = 'اطلاعات کارت را بررسی کنید. فقط با زدن «تأیید و ثبت نوبت» درخواست ثبت می‌شود.';
    }
}
$reply = ai_safe_reply($envelope['reply']);
$_SESSION['chat_history'] = array_slice(array_merge($history, [['role' => 'user', 'content' => $message], ['role' => 'assistant', 'content' => $reply]]), -12);
ai_usage_log($tokens, $proposalPublic ? 'proposed' : 'replied', $message);
json_out(['ok' => true, 'reply' => $reply, 'proposal' => $proposalPublic, 'availability' => $slotsDisplay]);
