param([switch]$Browser, [switch]$Chat, [switch]$ChatOnly)
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$run = Join-Path $root ('storage\test-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $run | Out-Null
$php = (& php -r 'echo PHP_BINARY;')
$config = Join-Path $run 'config.php'
$phpRun = $run.Replace('\','/').Replace("'", "\'")
$env:E2E_ADMIN_PASS = [guid]::NewGuid().ToString('N')
$env:E2E_BASE_URL = 'http://127.0.0.1:8010'
$env:BAGHERI_TEST_CONFIG = $config
$env:PHP_BINARY = $php
$text = @'
<?php
return [
 'driver'=>'sqlite', 'sqlite_path'=>'RUN/clinic.sqlite', 'test_mode'=>true,
 'storage_path'=>'RUN', 'log_path'=>'RUN/app.log', 'base_url'=>'http://127.0.0.1:8010',
 'app_secret'=>'LOCAL_FIXTURE_SECRET', 'debug'=>false, 'rate_limit'=>['max'=>100,'window'=>3600],
 'ai_enabled'=>true, 'ai_base_url'=>'http://127.0.0.1:8011/v1',
 'ai_api_key'=>'MOCK_KEY_NOT_A_REAL_SECRET', 'ai_model'=>'mock-clinic',
 'ai_timeout'=>2, 'ai_max_tokens'=>500, 'ai_daily_limit'=>100,
 'ai_session_limit'=>15, 'ai_ip_limit'=>60,
];
'@
[IO.File]::WriteAllText($config, $text.Replace('RUN', $phpRun), (New-Object Text.UTF8Encoding($false)))
$server = $null
$mock = $null
try {
    & $php (Join-Path $PSScriptRoot 'fixture.php')
    if ($LASTEXITCODE -ne 0) { throw 'Fixture setup failed' }
    [IO.File]::WriteAllText((Join-Path $run 'installed.lock'), 'fixture')
    $server = Start-Process $php -ArgumentList '-S','127.0.0.1:8010','-t',"`"$root\public_html`"" -WorkingDirectory $root -RedirectStandardOutput (Join-Path $run 'server.out') -RedirectStandardError (Join-Path $run 'server.err') -WindowStyle Hidden -PassThru
    if ($Chat) {
        $mock = Start-Process $php -ArgumentList '-S','127.0.0.1:8011',"`"$PSScriptRoot\mock-llm.php`"" -WorkingDirectory $root -RedirectStandardOutput (Join-Path $run 'mock.out') -RedirectStandardError (Join-Path $run 'mock.err') -WindowStyle Hidden -PassThru
        $env:E2E_CHAT = '1'
    }
    # Connection readiness, bounded to a few seconds; never long polling.
    for ($attempt=0; $attempt -lt 20; $attempt++) {
        try { Invoke-WebRequest "$env:E2E_BASE_URL/" -UseBasicParsing -TimeoutSec 1 | Out-Null; break } catch { if ($attempt -eq 19) { throw }; Start-Sleep -Milliseconds 150 }
    }
    if ($ChatOnly) {
        & $php (Join-Path $PSScriptRoot 'test_booking.php')
        if ($LASTEXITCODE -ne 0) { throw 'Booking regressions failed' }
        & $php (Join-Path $PSScriptRoot 'test_chat.php')
        if ($LASTEXITCODE -ne 0) { throw 'Chat tests failed' }
    } else {
        & powershell -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot 'e2e.ps1')
        if ($LASTEXITCODE -ne 0) { throw 'E2E tests failed' }
    }
    if ($Browser) {
        & node (Join-Path $PSScriptRoot 'browser-check.cjs')
        if ($LASTEXITCODE -ne 0) { throw 'Browser tests failed' }
    }
    Write-Output "PASS: fixture run; artifacts: $run"
} finally {
    foreach ($process in @($server,$mock)) { if ($process -and -not $process.HasExited) { Stop-Process -Id $process.Id -Force -ErrorAction SilentlyContinue } }
    Remove-Item Env:BAGHERI_TEST_CONFIG -ErrorAction SilentlyContinue
    Remove-Item Env:E2E_CHAT -ErrorAction SilentlyContinue
}
