$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$run = Join-Path $root ('storage/customization-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $run | Out-Null
$env:BAGHERI_TEST_CONFIG = Join-Path $run 'config.php'
$env:E2E_ADMIN_PASS = [guid]::NewGuid().ToString('N')
$env:E2E_BASE_URL = 'http://127.0.0.1:8015'
$fixturePath = $run.Replace('\','/')
$text = "<?php return ['driver'=>'sqlite','sqlite_path'=>'$fixturePath/clinic.sqlite','storage_path'=>'$fixturePath','log_path'=>'$fixturePath/app.log','base_url'=>'http://127.0.0.1:8015','app_secret'=>'FIXTURE_ONLY','test_mode'=>true];"
[IO.File]::WriteAllText($env:BAGHERI_TEST_CONFIG, $text, (New-Object Text.UTF8Encoding($false)))
$server = $null
try {
  php tools/fixture.php
  php tools/test_customization.php
  if ($LASTEXITCODE -ne 0) { throw 'Core failed' }
  $server = Start-Process php -ArgumentList '-S','127.0.0.1:8015','-t',"$root/public_html" -PassThru -RedirectStandardOutput "$run/server.out" -RedirectStandardError "$run/server.err" -WindowStyle Hidden
  node tools/customization-browser.cjs
  if ($LASTEXITCODE -ne 0) { throw 'Browser failed' }
} finally { if ($server) { Stop-Process -Id $server.Id -ErrorAction SilentlyContinue } }
