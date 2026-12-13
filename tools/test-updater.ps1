$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$run = Join-Path $root ('storage\updater-browser-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $run | Out-Null
foreach ($directory in @('public_html','lib','content')) { Copy-Item (Join-Path $root $directory) $run -Recurse }
Copy-Item (Join-Path $root 'version.json') $run
New-Item -ItemType Directory -Path (Join-Path $run 'storage') | Out-Null
$php = (& php -r 'echo PHP_BINARY;')
$savedConfig = $env:BAGHERI_TEST_CONFIG
$savedPassword = $env:E2E_ADMIN_PASS
$env:BAGHERI_TEST_CONFIG = Join-Path $run 'config.php'
$env:UPDATER_TEST_ROOT = $run
$env:E2E_ADMIN_PASS = [guid]::NewGuid().ToString('N')
$env:PHP_BINARY = $php
$phpRun = $run.Replace('\','/').Replace("'", "\'")
$text = @'
<?php return ['driver'=>'sqlite','sqlite_path'=>'RUN/storage/clinic.sqlite','storage_path'=>'RUN/storage','log_path'=>'RUN/storage/app.log','base_url'=>'http://127.0.0.1:8014','app_secret'=>'UPDATER_FIXTURE_ONLY','test_mode'=>true,'debug'=>false];
'@
[IO.File]::WriteAllText($env:BAGHERI_TEST_CONFIG, $text.Replace('RUN', $phpRun), (New-Object Text.UTF8Encoding($false)))
$server = $null
try {
    & $php (Join-Path $PSScriptRoot 'fixture.php')
    if ($LASTEXITCODE -ne 0) { throw 'Update fixture failed' }
    [IO.File]::WriteAllText((Join-Path $run 'storage/installed.lock'), 'fixture')
    & $php (Join-Path $PSScriptRoot 'update-fixture.php')
    if ($LASTEXITCODE -ne 0) { throw 'Update package fixtures failed' }
    $server = Start-Process $php -ArgumentList '-d','opcache.enable=0','-S','127.0.0.1:8014','-t',"`"$run\public_html`"" -WorkingDirectory $run -RedirectStandardOutput (Join-Path $run 'storage/server.out') -RedirectStandardError (Join-Path $run 'storage/server.err') -WindowStyle Hidden -PassThru
    & node (Join-Path $PSScriptRoot 'updater-browser.cjs')
    if ($LASTEXITCODE -ne 0) { throw 'Updater browser tests failed' }
    Write-Output "PASS: updater browser sandbox; artifacts: $run"
} finally {
    if ($server -and -not $server.HasExited) { Stop-Process -Id $server.Id -Force -ErrorAction SilentlyContinue }
    $env:BAGHERI_TEST_CONFIG = $savedConfig
    $env:E2E_ADMIN_PASS = $savedPassword
    Remove-Item Env:UPDATER_TEST_ROOT -ErrorAction SilentlyContinue
}
