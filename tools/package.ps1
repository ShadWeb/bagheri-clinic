param([string]$Output)
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$revision = (& git -C $root rev-parse --short HEAD).Trim()
if (-not $Output) { $Output = Join-Path $root "_build\bagheri-clinic-$revision.zip" }
$stage = Join-Path $root ('_build\package-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $stage -Force | Out-Null
foreach ($directory in @('public_html','lib','content')) { Copy-Item (Join-Path $root $directory) $stage -Recurse }
foreach ($file in @('config.sample.php','schema.sql','README.md','CHANGELOG.md','PROJECT_MAP.md')) { Copy-Item (Join-Path $root $file) $stage }
New-Item -ItemType Directory -Path (Join-Path $stage 'tools'),(Join-Path $stage 'storage') | Out-Null
Copy-Item (Join-Path $PSScriptRoot 'cloudflare-worker-proxy.js') (Join-Path $stage 'tools')
[IO.File]::WriteAllText((Join-Path $stage 'storage\.gitkeep'), '')
# ZipFile preserves .htaccess files; Compress-Archive can omit hidden entries.
Add-Type -AssemblyName System.IO.Compression.FileSystem
$absolute = [IO.Path]::GetFullPath($Output)
if (Test-Path $absolute) { throw "Output already exists: $absolute" }
[IO.Compression.ZipFile]::CreateFromDirectory($stage, $absolute)
$zip = [IO.Compression.ZipFile]::OpenRead($absolute)
try {
    $entries = @($zip.Entries | ForEach-Object { $_.FullName.Replace('\','/') })
    foreach ($required in @('public_html/.htaccess','public_html/_core/.htaccess','lib/ai.php','lib/jalali.php','content/chat-system.fa.txt')) {
        if ($entries -notcontains $required) { throw "Missing deploy file: $required" }
    }
    if ($entries -contains 'config.php' -or @($entries | Where-Object { $_ -match '\.(sqlite|log)$' }).Count -gt 0) { throw 'Private data in package' }
} finally { $zip.Dispose() }
Write-Output "Ready to upload (extract above public_html): $absolute"
