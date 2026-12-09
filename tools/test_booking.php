<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !getenv('BAGHERI_TEST_CONFIG')) exit(1);
require __DIR__ . '/../public_html/_core/bootstrap.php';
if (empty($CONFIG['test_mode'])) exit(1);
if (($argv[1] ?? '') === '--worker') {
    $data = json_decode(base64_decode($argv[2]), true);
    echo json_encode(create_appointment($data, 'chat'));
    exit;
}
$checks = 0;
function check_booking(string $label, bool $ok): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL booking: ' . $label);
    $checks++; echo 'PASS: ' . $label . PHP_EOL;
}
$saved = [];
foreach (['weekly_hours','slot_minutes','break_start','break_end','max_days_ahead'] as $key) $saved[$key] = (string) setting($key);
try {
    setting_set('weekly_hours', json_encode(array_fill(0,7,[['09:00','18:00']])));
    setting_set('slot_minutes','30'); setting_set('break_start','12:00'); setting_set('break_end','13:00');
    $date = (new DateTimeImmutable('today', clinic_tz()))->modify('+10 days')->format('Y-m-d');
    $data = ['name'=>'تست منطق','phone'=>'09120000222','service_id'=>1,'date'=>$date,'time'=>'09:00'];
    check_booking('Tehran process timezone forced',date_default_timezone_get() === 'Asia/Tehran');
    check_booking('MySQL TIME seconds parsed',time_to_min('09:30:00')===570);
    check_booking('full service cannot cross break',!slot_is_available($date,'11:30',60));
    check_booking('full service cannot cross closing',!slot_is_available($date,'17:30',60));
    check_booking('past dates not bookable',!date_is_bookable('2020-01-01')[0]);
    $future = (new DateTimeImmutable('today',clinic_tz()))->modify('+181 days')->format('Y-m-d');
    check_booking('max date cutoff enforced',!date_is_bookable($future)[0]);
    $today = date('Y-m-d'); $now = (int)date('H')*60 + (int)date('i');
    $free = slots_for_date($today);
    check_booking('today lead time enforced',!array_filter($free, static fn($time)=>time_to_min($time)<$now+15));
    $stmt = db()->prepare('INSERT INTO days_off (date,reason) VALUES (?,?)'); $stmt->execute([$date,'تست']);
    check_booking('day off closes public and admin calendar',slots_for_date($date)===[] && slots_for_date($date,true)===[]);
    $stmt=db()->prepare('DELETE FROM days_off WHERE date=?');$stmt->execute([$date]);
    $bad=create_appointment($data+['note'=>['invalid']]);
    check_booking('array booking field rejected safely',!$bad['ok'] && $bad['code']===422);
    setting_set('break_start',''); setting_set('break_end','');
    check_booking('cleared settings stay empty',setting('break_start','fallback')==='');
    $first=create_appointment($data);
    check_booking('normal appointment created',$first['ok']);
    $id=(int)$first['appointment']['id'];
    change_appointment_status($id,'cancelled');
    $replacement=$data;$replacement['time']='09:30';
    check_booking('replacement can occupy cancelled interval',create_appointment($replacement)['ok']);
    check_booking('reactivation cannot overlap different start time',!change_appointment_status($id,'confirmed'));
    db()->exec("DELETE FROM appointments WHERE name='تست منطق'");
    foreach ([['09:00','09:00'],['10:00','10:30']] as $times) {
        $processes=[];
        foreach ($times as $time) {
            $payload=$data;$payload['time']=$time;
            $pipes=[];
            $process=proc_open([PHP_BINARY,__FILE__,'--worker',base64_encode(json_encode($payload))],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            fclose($pipes[0]);$processes[]=[$process,$pipes];
        }
        $results=[];
        foreach ($processes as [$process,$pipes]) {
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            $exit=proc_close($process);if($exit!==0)throw new RuntimeException($err);
            $results[]=json_decode($out,true);
        }
        check_booking('concurrent '.implode('/',$times).' has one winner',count(array_filter($results,static fn($r)=>$r['ok']))===1 && count(array_filter($results,static fn($r)=>($r['code']??0)===409))===1);
        db()->exec("DELETE FROM appointments WHERE name='تست منطق'");
    }
    echo "PASS: $checks booking/security regressions.\n";
} finally {
    foreach ($saved as $key=>$value) setting_set($key,$value);
    db()->exec("DELETE FROM appointments WHERE name='تست منطق'");
}
