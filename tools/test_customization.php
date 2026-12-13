<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !getenv('BAGHERI_TEST_CONFIG')) exit(1);
require __DIR__ . '/../public_html/_core/bootstrap.php';
require APP_ROOT . '/lib/ai.php';
require WEB_ROOT . '/_core/site_content.php';
if (empty($CONFIG['test_mode'])) exit(1);
function check_custom(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); echo "PASS: $label\n"; }
$saved = settings_cache();
try {
    setting_set('booking_mode', 'day');
    setting_set('weekly_hours', json_encode(array_fill(0, 7, [['08:00','22:00']])));
    $date = date('Y-m-d', strtotime('+2 days'));
    db()->prepare('DELETE FROM days_off WHERE date=?')->execute([$date]);
    $service = (int) db()->query('SELECT id FROM services WHERE is_active=1 LIMIT 1')->fetchColumn();
    $input = ['name'=>'تست درخواست روز', 'phone'=>'09123456789', 'service_id'=>$service, 'date'=>$date, 'time'=>''];
    $a = create_appointment($input); $b = create_appointment($input);
    check_custom($a['ok'] && $b['ok'], 'multiple day requests do not occupy a fabricated time');
    $id = (int) $a['appointment']['id']; $second = (int) $b['appointment']['id'];
    check_custom(appointment_public_summary($a['appointment'])['time'] === '' && otp_patient_can_cancel($a['appointment']), 'patient sees callback request without midnight and can cancel');
    check_custom(!change_appointment_status($id, 'confirmed'), 'day request cannot be confirmed without a real time');
    $time = slots_for_date($date, true)[0];
    check_custom(schedule_day_request($id, $time), 'secretary assigns an available real time');
    check_custom(!schedule_day_request($second, $time), 'secretary cannot double book a time');
    check_custom(otp_patient_cancel($second, '09123456789')['ok'], 'patient cancels own callback request');
    ai_save_panel_key('TEST_PANEL_SECRET_ONLY');
    check_custom(ai_panel_key() === 'TEST_PANEL_SECRET_ONLY' && !str_contains((string) setting('ai_key_encrypted'), 'TEST_PANEL_SECRET_ONLY'), 'panel API key is encrypted and readable only on server');
    check_custom(!str_contains(ai_safe_reply('TEST_PANEL_SECRET_ONLY'), 'TEST_PANEL_SECRET_ONLY'), 'provider cannot echo panel API key');
    $key = hash('sha256', 'نمونه کارها');
    setting_set('site_content', json_encode(['texts'=>[$key=>'<script>alert(1)</script>'], 'hidden'=>['about'=>true]]));
    $html = site_customize_html('<p>نمونه کارها</p><section id="about"><p>test</p></section><script>const x="نمونه کارها";</script>');
    check_custom(str_contains($html, '&lt;script&gt;') && !str_contains($html, 'id="about"') && str_contains($html, 'const x="نمونه کارها"'), 'content edits escape markup, hide sections and preserve scripts');
    check_custom(count(site_content_defaults()['texts']) > 70 && count(site_content_defaults()['images']) >= 14, 'content editor discovers site copy and images');
    check_custom(!site_image_allowed('../config.php'), 'image paths cannot access private files');
} finally {
    db()->exec("DELETE FROM appointments WHERE name='تست درخواست روز'");
    foreach (array_diff(array_keys(settings_cache()), array_keys($saved)) as $key) db()->prepare('DELETE FROM settings WHERE skey=?')->execute([$key]);
    foreach ($saved as $key=>$value) setting_set($key, $value);
    settings_cache(true);
}
