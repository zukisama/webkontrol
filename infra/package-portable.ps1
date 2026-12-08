$ErrorActionPreference = 'Stop'

$root = Resolve-Path (Join-Path $PSScriptRoot '..')
$packageName = 'angin-surga-laravel-baileys-portable'
$zipPath = Join-Path $root "$packageName.zip"
$tempRoot = [IO.Path]::GetFullPath([IO.Path]::GetTempPath())
$stage = [IO.Path]::GetFullPath((Join-Path $tempRoot "$packageName-stage"))
$target = Join-Path $stage $packageName

if (-not $stage.StartsWith($tempRoot, [StringComparison]::OrdinalIgnoreCase)) {
    throw "Stage path tidak aman: $stage"
}

if (Test-Path $stage) {
    Remove-Item -LiteralPath $stage -Recurse -Force
}

New-Item -ItemType Directory -Force $target | Out-Null

$excludeDirs = @(
    (Join-Path $root 'node_modules'),
    (Join-Path $root '.venv'),
    (Join-Path $root '.wwebjs_auth'),
    (Join-Path $root '.wwebjs_cache'),
    (Join-Path $root 'laravel\vendor'),
    (Join-Path $root 'laravel\storage\framework\cache'),
    (Join-Path $root 'laravel\storage\framework\sessions'),
    (Join-Path $root 'laravel\storage\framework\views'),
    (Join-Path $root 'storage\gdrive-temp'),
    (Join-Path $root 'storage\gdrive-output'),
    (Join-Path $root 'baileys-service\node_modules'),
    (Join-Path $root 'baileys-service\auth'),
    (Join-Path $root 'baileys-service\storage\incoming'),
    (Join-Path $root 'tools\downloads'),
    (Join-Path $root 'tools\php'),
    (Join-Path $root 'tools\node'),
    (Join-Path $root 'tools\caddy'),
    (Join-Path $root 'tools\composer'),
    (Join-Path $root 'tools\ffmpeg'),
    (Join-Path $root 'tmp')
)

$excludeFiles = @(
    '*.zip',
    '*.log',
    'token.pickle',
    'gdrive_oauth_state.json',
    'gdrive_autocut_payload.json',
    'gdrive_autocut_status.json',
    'folder-picker-result.json',
    'groups-cache.json',
    'gdrive_autocut.pid',
    'service-autostart.pid',
    'gdrive_autocut.stop',
    '04-advanced-config.png'
)

$args = @(
    $root.Path,
    $target,
    '/E',
    '/NFL',
    '/NDL',
    '/NJH',
    '/NJS',
    '/NP',
    '/XD'
) + $excludeDirs + @('/XF') + $excludeFiles

robocopy @args | Out-Null

if ($LASTEXITCODE -gt 7) {
    throw "Robocopy gagal dengan exit code $LASTEXITCODE"
}

if (Test-Path $zipPath) {
    Remove-Item -LiteralPath $zipPath -Force
}

Compress-Archive -Path $target -DestinationPath $zipPath -Force
Remove-Item -LiteralPath $stage -Recurse -Force

Write-Output "Paket portable dibuat:"
Write-Output $zipPath
