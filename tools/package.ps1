param([string]$Output)
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
if ($Output) { & php (Join-Path $PSScriptRoot 'release.php') build $Output }
else { & php (Join-Path $PSScriptRoot 'release.php') build }
if ($LASTEXITCODE -ne 0) { throw 'Signed production packaging failed' }
if ($Output) {
    & php (Join-Path $PSScriptRoot 'verify-release.php') $Output
    if ($LASTEXITCODE -ne 0) { throw 'Production ZIP verification failed' }
}
