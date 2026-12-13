$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$run = Join-Path $root ('storage\installer-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $run | Out-Null
foreach ($directory in @('public_html','lib','content')) { Copy-Item (Join-Path $root $directory) $run -Recurse }
New-Item -ItemType Directory -Path (Join-Path $run 'storage') | Out-Null
$php = (& php -r 'echo PHP_BINARY;')
$savedConfig = $env:BAGHERI_TEST_CONFIG
$savedToken = $env:BAGHERI_INSTALL_TOKEN
Remove-Item Env:BAGHERI_TEST_CONFIG -ErrorAction SilentlyContinue
$env:BAGHERI_INSTALL_TOKEN = (& $php -r 'echo bin2hex(random_bytes(32));')
$env:INSTALLER_TEST_ROOT = $run
$env:PHP_BINARY = $php
$server = $null
try {
    $server = Start-Process $php -ArgumentList '-d','opcache.enable=0','-S','127.0.0.1:8013','-t',"`"$run\public_html`"" -WorkingDirectory $run -RedirectStandardOutput (Join-Path $run 'server.out') -RedirectStandardError (Join-Path $run 'server.err') -WindowStyle Hidden -PassThru
    & node (Join-Path $PSScriptRoot 'installer-browser.cjs')
    if ($LASTEXITCODE -ne 0) { throw 'Installer browser tests failed' }
    Write-Output "PASS: installer sandbox; artifacts: $run"
} finally {
    if ($server -and -not $server.HasExited) { Stop-Process -Id $server.Id -Force -ErrorAction SilentlyContinue }
    if ($savedConfig) { $env:BAGHERI_TEST_CONFIG = $savedConfig }
    $env:BAGHERI_INSTALL_TOKEN = $savedToken
    Remove-Item Env:INSTALLER_TEST_ROOT -ErrorAction SilentlyContinue
}
