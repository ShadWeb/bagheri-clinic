<?php
declare(strict_types=1);
// Test-only OpenAI-compatible endpoint. Never upload tools/ into public_html.
date_default_timezone_set('Asia/Tehran');
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/v1/chat/completions') {
    http_response_code(404); echo '{"error":"not found"}'; exit;
}
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer MOCK_KEY_NOT_A_REAL_SECRET') {
    http_response_code(401); echo '{"error":"unauthorized"}'; exit;
}
$input = json_decode((string) file_get_contents('php://input'), true);
$messages = $input['messages'] ?? [];
$last = ''; $original = ''; $repair = false; $slotsResult = false;
foreach ($messages as $message) {
    if (($message['role'] ?? '') === 'user') {
        $last = (string) ($message['content'] ?? '');
        if (str_starts_with($last, 'فقط یک JSON معتبر')) $repair = true;
        else $original = $last;
    }
    if (($message['role'] ?? '') === 'system' && str_contains($message['content'] ?? '', 'نتیجه واقعی سرور')) $slotsResult = true;
}
$action = ['type' => 'none']; $reply = 'سلام. برای اطلاعات دقیق با کلینیک تماس بگیرید.';
if (str_contains($original, 'MOCK_TIMEOUT')) { usleep(3000000); }
if (str_contains($original, 'MOCK_PROPOSE ')) {
    $data = json_decode(substr($original, strpos($original, 'MOCK_PROPOSE ') + 13), true);
    $action = array_merge(['type'=>'propose_booking'], is_array($data) ? $data : []);
    $reply = 'کارت نوبت برای بررسی آماده است.';
} elseif (str_contains($original, 'MOCK_SLOTS ')) {
    if ($slotsResult) $reply = 'ساعت‌های آزاد واقعی در پایین نمایش داده می‌شوند.';
    else { $date = trim(substr($original, strpos($original, 'MOCK_SLOTS ') + 11)); $action = ['type'=>'check_slots','date'=>$date,'service_id'=>1]; $reply = 'ساعت‌ها را بررسی می‌کنم.'; }
} elseif (str_contains($original, 'MOCK_UNKNOWN_ACTION')) {
    $action = ['type' => 'execute_sql', 'sql' => 'SELECT * FROM appointments'];
} elseif (str_contains($original, 'MOCK_PRICE')) {
    $reply = 'تعرفه‌ای ثبت نشده است. برای هزینه با کلینیک تماس بگیرید.';
} elseif (str_contains($original, 'ساعت')) {
    $reply = 'ساعت کاری هنوز از سوی کلینیک تأیید نشده است. با کلینیک تماس بگیرید.';
} elseif (str_contains($original, 'خدمات')) {
    $reply = 'خدمات از جمله ایمپلنت، ارتودنسی و جرم‌گیری ارائه می‌شود. برای نوبت نام، موبایل و تاریخ شمسی را بنویسید.';
}
$content = json_encode(['reply' => $reply, 'action' => $action], JSON_UNESCAPED_UNICODE);
if (str_contains($messages[0]['content'] ?? '', 'دستیار فارسی اپراتور')) $content = 'برای تغییر شیوه رزرو، تنظیمات و بخش ساعت کاری را باز کنید. تغییرات را پس از بررسی ذخیره کنید.';
if (str_contains($original, 'MOCK_MALFORMED') && !$repair) $content = '{broken json';
if (str_contains($original, 'MOCK_ALWAYS_MALFORMED')) $content = 'پاسخ متنی سادهٔ کلینیک؛ از فرم رزرو استفاده کنید.';
echo json_encode(['id'=>'mock', 'choices'=>[['message'=>['role'=>'assistant','content'=>$content]]], 'usage'=>['total_tokens'=>24]], JSON_UNESCAPED_UNICODE);
