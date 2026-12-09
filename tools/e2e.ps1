$ErrorActionPreference = 'Stop'

# Local test hygiene: clear rate-limit buckets and previous test rows.
$rateDir = if ($env:BAGHERI_TEST_CONFIG) { Join-Path (Split-Path $env:BAGHERI_TEST_CONFIG) 'ratelimit' } else { Join-Path $PSScriptRoot '..\storage\ratelimit' }
if (Test-Path $rateDir) { Get-ChildItem $rateDir -File | Remove-Item -Force }
& php (Join-Path $PSScriptRoot 'reset_test.php') | Out-Null
$base = if ($env:E2E_BASE_URL) { $env:E2E_BASE_URL } else { 'http://localhost:8000' }
$adminUser = if ($env:E2E_ADMIN_USER) { $env:E2E_ADMIN_USER } else { 'admin' }
$adminPass = $env:E2E_ADMIN_PASS
if (-not $adminPass) { throw 'Set E2E_ADMIN_PASS to the local admin password before running this script.' }
$ok = 0
$fail = 0
$testDates = (& php (Join-Path $PSScriptRoot 'test_dates.php')) | ConvertFrom-Json
$bookDate = $testDates.booking
$manualDate = $testDates.manual
$closedDate = $testDates.closed

function Check($name, $condition, $detail = '') {
    if ($condition) { $script:ok++; Write-Output "PASS  $name" }
    else { $script:fail++; Write-Output "FAIL  $name  $detail" }
}

# 1. Landing page
$landing = Invoke-WebRequest -Uri "$base/" -SessionVariable web -UseBasicParsing
Check 'home 200' ($landing.StatusCode -eq 200) $landing.StatusCode
Check 'home title' ($landing.Content -match 'کلینیک دندانپزشکی دکتر رضا باقری')
Check 'home booking form' ($landing.Content -match 'id="bf"')
Check 'home hero tooth' ($landing.Content -match 'hero-tooth.svg')
Check 'home no google fonts' (-not ($landing.Content -match 'fonts.googleapis.com'))
Check 'home no fake stats' (-not ($landing.Content -match '\+۱۰ سال|۱۰k|۹۹٪'))
Check 'home no broken placeholder address dots' (-not ($landing.Content -match '\.\.\.\.\.\.'))
Check 'home council hidden' (-not ($landing.Content -match 'کد نظام پزشکی'))
Check 'home has JSON-LD Dentist' ($landing.Content -match '"@type":\s*"Dentist"')
Check 'home has self-hosted css' ($landing.Content -match 'assets/css/style.css')

$csrf = [regex]::Match($landing.Content, 'id="bk-csrf" value="([^"]+)"').Groups[1].Value
Check 'home csrf token' ($csrf.Length -eq 64) $csrf.Length

# 2. Services API
$services = Invoke-RestMethod -Uri "$base/api/services.php" -WebSession $web
Check 'services ok' ($services.ok -eq $true)
Check 'services count' ($services.services.Count -ge 6) $services.services.Count
$serviceId = $services.services[0].id

# 3. Slots API (next open day, independent of the date tests are run)
$slots = Invoke-RestMethod -Uri "$base/api/slots.php?date=$bookDate" -WebSession $web
Check 'slots ok' ($slots.ok -eq $true)
Check 'slots non-empty' ($slots.slots.Count -gt 0) ($slots.slots -join ',')
Check 'slots has Jalali weekday' ($slots.weekday_fa -match '[\u0600-\u06FF]') $slots.weekday_fa
$slot = $slots.slots[0]

# Service duration must be applied by the same slot API used at booking time.
$longSlots = Invoke-RestMethod -Uri "$base/api/slots.php?date=$bookDate&service_id=$serviceId" -WebSession $web
Check 'service duration slots ok' ($longSlots.ok -eq $true)
Check 'service duration does not add slots' ($longSlots.slots.Count -le $slots.slots.Count) "$($longSlots.slots.Count) > $($slots.slots.Count)"

# Next closed day from the deterministic clinic schedule.
$closed = Invoke-RestMethod -Uri "$base/api/slots.php?date=$closedDate" -WebSession $web
Check 'thursday closed' ($closed.slots.Count -eq 0) ($closed.slots -join ',')

# 4. Booking (JSON)
$payload = @{
    name = 'تست خودکار'; phone = '09120000000'; service_id = $serviceId
    date = $bookDate; time = $slot; note = 'رزرو تست'; csrf = $csrf; website = ''
} | ConvertTo-Json -Compress
$book = Invoke-RestMethod -Uri "$base/api/book.php" -Method POST -WebSession $web -ContentType 'application/json; charset=utf-8' -Body ([Text.Encoding]::UTF8.GetBytes($payload))
Check 'book ok' ($book.ok -eq $true) ($book | ConvertTo-Json -Compress)
Check 'book appointment id' ($book.appointment.id -gt 0) $book.appointment.id
Check 'book persian date' ($book.appointment.date_fa -match '[\u06F0-\u06F9]')
Check 'book status pending' ($book.appointment.status -eq 'pending')
$appointmentId = $book.appointment.id

# 5. Duplicate booking must fail with 409
$dupCode = 0
$dupBody = ''
try {
    Invoke-RestMethod -Uri "$base/api/book.php" -Method POST -WebSession $web -ContentType 'application/json; charset=utf-8' -Body ([Text.Encoding]::UTF8.GetBytes($payload)) | Out-Null
    $dupCode = 200
} catch {
    $dupCode = [int]$_.Exception.Response.StatusCode
    $dupBody = $_.ErrorDetails.Message
}
Check 'duplicate blocked 409' ($dupCode -eq 409) "$dupCode $dupBody"

# 6. Honeypot silently accepted, nothing created
$honeypot = $payload | ConvertFrom-Json
$honeypot.website = 'http://spam.example'
$hp = Invoke-RestMethod -Uri "$base/api/book.php" -Method POST -WebSession $web -ContentType 'application/json; charset=utf-8' -Body ([Text.Encoding]::UTF8.GetBytes(($honeypot | ConvertTo-Json -Compress)))
Check 'honeypot accepted silently' ($hp.ok -eq $true -and $null -eq $hp.appointment)

# 7. Slots now exclude the booked time
$slots2 = Invoke-RestMethod -Uri "$base/api/slots.php?date=$bookDate" -WebSession $web
Check 'booked slot removed' (-not ($slots2.slots -contains $slot)) $slot

# 8. Admin login
$loginPage = Invoke-WebRequest -Uri "$base/admin/login.php" -SessionVariable admin -UseBasicParsing
$loginCsrf = [regex]::Match($loginPage.Content, 'name="csrf" value="([^"]+)"').Groups[1].Value
$login = Invoke-WebRequest -Uri "$base/admin/login.php" -Method POST -WebSession $admin -Body @{ csrf = $loginCsrf; username = $adminUser; password = $adminPass } -UseBasicParsing
Check 'admin login 200' ($login.StatusCode -eq 200) $login.StatusCode
Check 'admin login lands on dashboard' ($login.Content -match 'نوبت امروز')
$dash = Invoke-WebRequest -Uri "$base/admin/index.php" -WebSession $admin -UseBasicParsing
Check 'dashboard 200' ($dash.StatusCode -eq 200) $dash.StatusCode
Check 'dashboard shows stats' ($dash.Content -match 'نوبت امروز')
Check 'dashboard shows booking' ($dash.Content -match 'تست خودکار')

# 9. Appointments list + filters
$appts = Invoke-WebRequest -Uri "$base/admin/appointments.php?status=pending" -WebSession $admin -UseBasicParsing
Check 'appointments 200' ($appts.StatusCode -eq 200) $appts.StatusCode
Check 'appointments finds pending' ($appts.Content -match 'تست خودکار')
Check 'appointments filter selected' ($appts.Content -match 'value="pending" selected')
Check 'admin Jalali date pickers' ($appts.Content -match 'data-jalali-picker' -and $appts.Content -notmatch 'type="date"')
Check 'admin no Gregorian visible labels' ($appts.Content -notmatch '\(میلادی\)')
$csv = Invoke-WebRequest -Uri "$base/admin/appointments.php?export=csv" -WebSession $admin -UseBasicParsing
Check 'CSV UTF-8 and Jalali export' ($csv.Headers['Content-Type'] -match 'text/csv' -and $csv.Content -match 'تاریخ شمسی' -and $csv.Content -match 'تست خودکار')
$quick = Invoke-WebRequest -Uri "$base/admin/appointments.php?quick=tomorrow" -WebSession $admin -UseBasicParsing
Check 'admin quick filter' ($quick.Content -match 'فیلتر سریع' -and $quick.Content -match 'data-jalali-picker')

$apptCsrf = [regex]::Match($appts.Content, 'name="csrf" value="([^"]+)"').Groups[1].Value
$confirm = Invoke-WebRequest -Uri "$base/admin/appointments.php" -Method POST -WebSession $admin -Body @{ csrf = $apptCsrf; action = 'status'; id = $appointmentId; status = 'confirmed'; return = 'appointments.php?status=pending' } -UseBasicParsing
Check 'confirm action applied' ($confirm.Content -match 'تأییدشده')

$pendingNow = Invoke-RestMethod -Uri "$base/api/slots.php?date=$bookDate"
Check 'confirmed still blocks slot' (-not ($pendingNow.slots -contains $slot))

$cancel = Invoke-WebRequest -Uri "$base/admin/appointments.php" -Method POST -WebSession $admin -Body @{ csrf = $apptCsrf; action = 'status'; id = $appointmentId; status = 'cancelled'; return = 'appointments.php' } -UseBasicParsing
Check 'cancel action applied' ($cancel.Content -match 'لغوشده')

$afterCancel = Invoke-RestMethod -Uri "$base/api/slots.php?date=$bookDate"
Check 'cancelled frees slot' ($afterCancel.slots -contains $slot) ($afterCancel.slots -join ',')

# 10. Admin pages render
foreach ($page in @('services.php', 'settings.php', 'password.php')) {
    $r = Invoke-WebRequest -Uri "$base/admin/$page" -WebSession $admin -UseBasicParsing
    Check "admin $page 200" ($r.StatusCode -eq 200) $r.StatusCode
}

# 11. CSRF rejection on booking
$badCsrf = 0
try {
    Invoke-RestMethod -Uri "$base/api/book.php" -Method POST -WebSession $web -ContentType 'application/json; charset=utf-8' -Body ([Text.Encoding]::UTF8.GetBytes((@{ name = 'x'; phone = '09120000001'; service_id = $serviceId; date = $bookDate; time = '19:30'; csrf = 'bad'; website = '' } | ConvertTo-Json -Compress))) | Out-Null
    $badCsrf = 200
} catch { $badCsrf = [int]$_.Exception.Response.StatusCode }
Check 'bad csrf rejected 419' ($badCsrf -eq 419) $badCsrf

# Invalid JSON must be rejected without a PHP warning/HTML response.
$jsonCode = 0
$jsonBody = ''
try {
    Invoke-WebRequest -Uri "$base/api/book.php" -Method POST -WebSession $web -ContentType 'application/json; charset=utf-8' -Body '{"bad":' -UseBasicParsing | Out-Null
    $jsonCode = 200
} catch {
    $jsonCode = [int]$_.Exception.Response.StatusCode
    $jsonBody = $_.ErrorDetails.Message
}
Check 'invalid JSON rejected 400' ($jsonCode -eq 400) "$jsonCode $jsonBody"

# 12. Unauthenticated admin access redirects
$anon = Invoke-WebRequest -Uri "$base/admin/index.php" -UseBasicParsing
Check 'admin anon lands on login' ($anon.Content -match 'ورود مدیر')

# 13. Installer locked
$inst = Invoke-WebRequest -Uri "$base/install.php" -UseBasicParsing
Check 'installer locked' ($inst.Content -match 'نصب قبلاً انجام شده')


# 14. Settings save
$settingsPage = Invoke-WebRequest -Uri "$base/admin/settings.php" -WebSession $admin -UseBasicParsing
$setCsrf = [regex]::Match($settingsPage.Content, 'name="csrf" value="([^"]+)"').Groups[1].Value
$settingsForm = [ordered]@{
  csrf = $setCsrf; action = 'save'
  name_fa = 'کلینیک دندانپزشکی دکتر رضا باقری'; doctor_name = 'دکتر رضا باقری'; specialty_fa = 'دندانپزشکی تخصصی و زیبایی'
  address_fa = 'تهران، خیابان ستارخان — نشانی دقیق در انتظار تأیید'; hours_text_fa = 'شنبه تا چهارشنبه ۱۲ تا ۲۰ — در انتظار تأیید'
  phone1_fa = '۰۲۱-XXXXXXXX'; phone1 = ''; phone2_fa = ''; phone2 = ''; whatsapp = ''; instagram = ''
  lat = ''; lng = ''; map_query = 'مطب دندانپزشکی دکتر رضا باقری تهران ستارخان'
  council_code = '58843'
  slot_minutes = '30'; break_start = '13:30'; break_end = '14:30'; max_days_ahead = '30'
  seo_title = 'کلینیک دندانپزشکی دکتر رضا باقری | رزرو نوبت آنلاین'
  seo_description = 'کلینیک دندانپزشکی دکتر رضا باقری در تهران؛ ایمپلنت، طرح لبخند، ارتودنسی، جراحی دندان عقل و پروتز. نوبت خود را آنلاین رزرو کنید.'
  address_pending = '1'; hours_pending = '1'
}
foreach ($key in 6,0,1,2,3) {
  $settingsForm["wh[$key][0][start]"] = '12:00'
  $settingsForm["wh[$key][0][end]"] = '20:00'
}
$save = Invoke-WebRequest -Uri "$base/admin/settings.php" -Method POST -WebSession $admin -Body $settingsForm -UseBasicParsing
Check 'settings save' ($save.Content -match 'تنظیمات ذخیره شد') $save.StatusCode
Check 'settings weekly persisted' ($save.Content -match 'name="wh\[6\]\[0\]\[start\]" value="12:00"')

# 15. Service CRUD
$svcPage = Invoke-WebRequest -Uri "$base/admin/services.php" -WebSession $admin -UseBasicParsing
$svcCsrf = [regex]::Match($svcPage.Content, 'name="csrf" value="([^"]+)"').Groups[1].Value
$addSvc = Invoke-WebRequest -Uri "$base/admin/services.php" -Method POST -WebSession $admin -Body @{ csrf = $svcCsrf; action = 'save'; id = '0'; title = 'تست خدمت موقت'; duration_min = '30'; sort = '999'; is_active = '1' } -UseBasicParsing
Check 'service add' ($addSvc.Content -match 'خدمت جدید اضافه شد')
Check 'service visible' ($addSvc.Content -match 'تست خدمت موقت')
$svcList = Invoke-RestMethod -Uri "$base/api/services.php"
$temp = $svcList.services | Where-Object { $_.title -eq 'تست خدمت موقت' } | Select-Object -First 1
Check 'service in api' ($null -ne $temp)
if ($temp) {
  $delSvc = Invoke-WebRequest -Uri "$base/admin/services.php" -Method POST -WebSession $admin -Body @{ csrf = $svcCsrf; action = 'delete'; id = "$($temp.id)" } -UseBasicParsing
  Check 'service delete' ($delSvc.Content -match 'خدمت حذف شد')
}

# 16. Manual admin create + duplicate guard
$manPage = Invoke-WebRequest -Uri "$base/admin/appointments.php" -WebSession $admin -UseBasicParsing
$manCsrf = [regex]::Match($manPage.Content, 'name="csrf" value="([^"]+)"').Groups[1].Value
$man = Invoke-WebRequest -Uri "$base/admin/appointments.php" -Method POST -WebSession $admin -Body @{ csrf = $manCsrf; action = 'create'; name = 'تست خودکار'; phone = '09120000009'; service_id = "$serviceId"; date = $manualDate; time = '12:00'; status = 'confirmed'; note = 'دستی' } -UseBasicParsing
Check 'manual create' ($man.Content -match 'نوبت دستی برای')
$manDup = Invoke-WebRequest -Uri "$base/admin/appointments.php" -Method POST -WebSession $admin -Body @{ csrf = $manCsrf; action = 'create'; name = 'تست خودکار'; phone = '09120000009'; service_id = "$serviceId"; date = $manualDate; time = '12:00'; status = 'confirmed'; note = '' } -UseBasicParsing
Check 'manual duplicate blocked' ($manDup.Content -match 'این ساعت همین الان رزرو شد')

# 17. Admin backfill for a past date
$back = Invoke-WebRequest -Uri "$base/admin/appointments.php" -Method POST -WebSession $admin -Body @{ csrf = $manCsrf; action = 'create'; name = 'تست خودکار'; phone = '09120000010'; service_id = "$serviceId"; date = '2020-01-01'; time = '12:00'; status = 'done'; note = 'گذشته' } -UseBasicParsing
Check 'manual backfill past date' ($back.Content -match 'نوبت دستی برای')
# Shared date conversion and leap-year regressions (Node is test-only).
& php (Join-Path $PSScriptRoot 'test_jalali.php')
Check 'PHP Jalali long range' ($LASTEXITCODE -eq 0)
$env:PHP_BINARY = (& php -r 'echo PHP_BINARY;')
& node (Join-Path $PSScriptRoot 'test_jalali.js')
Check 'PHP and JS Jalali parity' ($LASTEXITCODE -eq 0)

# Cleanup local test rows
& php (Join-Path $PSScriptRoot 'reset_test.php') | Out-Null
if ($env:E2E_CHAT -eq '1') {
    & php (Join-Path $PSScriptRoot 'test_booking.php')
    Check 'booking concurrency and security regressions' ($LASTEXITCODE -eq 0)
    & php (Join-Path $PSScriptRoot 'test_chat.php')
    Check 'chat mock regression suite' ($LASTEXITCODE -eq 0)
}
Write-Output "----"
Write-Output "PASS=$ok FAIL=$fail"
if ($fail -gt 0) { exit 1 }
