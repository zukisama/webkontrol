$ErrorActionPreference = 'SilentlyContinue'

$root = Resolve-Path (Join-Path $PSScriptRoot '..')
$configPath = Join-Path $root 'gdrive_config.json'
$storage = Join-Path $root 'storage'
$pidPath = Join-Path $storage 'gdrive_autocut.pid'
$stopPath = Join-Path $storage 'gdrive_autocut.stop'
$payloadPath = Join-Path $storage 'gdrive_autocut_payload.json'
$statusPath = Join-Path $storage 'gdrive_autocut_status.json'
$logPath = Join-Path $storage 'gdrive_autocut.log'
$tokenPath = Join-Path $root 'token.pickle'
$worker = Join-Path $root 'tools\gdrive_autocut_worker.py'
$venvPython = Join-Path $root '.venv\Scripts\python.exe'

New-Item -ItemType Directory -Force $storage | Out-Null

function Add-AutocutLog([string] $message) {
    $stamp = Get-Date -Format 'HH:mm:ss'
    Add-Content -LiteralPath $logPath -Value "[$stamp] $message"
}

function Write-AutocutStatus([hashtable] $updates) {
    $current = @{}
    if (Test-Path $statusPath) {
        try {
            $raw = Get-Content -Raw -LiteralPath $statusPath
            $decoded = $raw | ConvertFrom-Json
            foreach ($prop in $decoded.PSObject.Properties) {
                $current[$prop.Name] = $prop.Value
            }
        } catch {
            $current = @{}
        }
    }

    foreach ($key in $updates.Keys) {
        $current[$key] = $updates[$key]
    }
    $current['updated_at'] = (Get-Date).ToString('o')
    $current | ConvertTo-Json -Depth 8 | Set-Content -LiteralPath $statusPath -Encoding UTF8
}

function Test-AutocutRunning {
    if (-not (Test-Path $pidPath)) {
        return $false
    }

    $pidValue = 0
    [int]::TryParse((Get-Content -Raw -LiteralPath $pidPath).Trim(), [ref] $pidValue) | Out-Null
    if ($pidValue -le 0) {
        Remove-Item -LiteralPath $pidPath -Force -ErrorAction SilentlyContinue
        return $false
    }

    $process = Get-Process -Id $pidValue -ErrorAction SilentlyContinue
    if ($process) {
        return $true
    }

    Remove-Item -LiteralPath $pidPath -Force -ErrorAction SilentlyContinue
    Add-AutocutLog "PID Auto Cut lama tidak aktif, marker dibersihkan."
    return $false
}

function Get-JsonValue($object, [string] $name, $default) {
    if ($null -ne $object -and ($object.PSObject.Properties.Name -contains $name) -and $null -ne $object.$name) {
        return $object.$name
    }

    return $default
}

if (-not (Test-Path $configPath)) {
    return
}

try {
    $config = Get-Content -Raw -LiteralPath $configPath | ConvertFrom-Json
} catch {
    Add-AutocutLog "Auto-start monitor skip: gdrive_config.json tidak valid."
    return
}

$monitorMode = [int](Get-JsonValue $config 'monitor_mode' 0)
if ($monitorMode -ne 1) {
    return
}

if (Test-AutocutRunning) {
    return
}

if (Test-Path $stopPath) {
    Write-AutocutStatus @{
        running = $false
        mode = 'monitor'
        message = 'Auto-start monitor ditahan karena Stop pernah ditekan'
        connected = (Test-Path $tokenPath)
    }
    return
}

if (-not (Test-Path $tokenPath)) {
    Write-AutocutStatus @{
        running = $false
        mode = 'monitor'
        message = 'Auto-start monitor aktif, tapi Google Drive belum login'
        connected = $false
    }
    return
}

if (-not (Test-Path $worker)) {
    Add-AutocutLog "Auto-start monitor gagal: worker tidak ditemukan."
    return
}

$payload = [ordered]@{
    mode = 'monitor'
    tv = [string](Get-JsonValue $config 'selected_tv' 'BANTEN TV')
    monitor_all_tvs = ([int](Get-JsonValue $config 'monitor_all_tvs' 0) -eq 1)
    monitor_all_dates = ([int](Get-JsonValue $config 'monitor_all_dates' 0) -eq 1)
    monitor_dates = [string](Get-JsonValue $config 'monitor_dates' (Get-Date -Format 'dd MM yyyy'))
    continuous = $true
    autostart = $true
}
$targetLabel = if ($payload.monitor_all_tvs) { 'Semua TV' } else { $payload.tv }

$payload | ConvertTo-Json -Depth 8 | Set-Content -LiteralPath $payloadPath -Encoding UTF8
# Pastikan tanpa BOM supaya Python json.loads bisa parse
$utf8NoBom = New-Object System.Text.UTF8Encoding($false)
$content = [System.IO.File]::ReadAllBytes($payloadPath)
if (-not ($content[0] -eq 0xEF -and $content[1] -eq 0xBB -and $content[2] -eq 0xBF)) {
    # already no BOM
} else {
    # strip BOM
    $contentNoBom = $content[3..($content.Length - 1)]
    [System.IO.File]::WriteAllBytes($payloadPath, $contentNoBom)
}
Write-AutocutStatus @{
    running = $true
    mode = 'monitor'
    message = 'Menjalankan Auto Cut monitor dari auto-start...'
    connected = $true
}

$python = if (Test-Path $venvPython) { $venvPython } else { 'py' }
$arguments = if (Test-Path $venvPython) {
    @($worker, 'run', '--payload', $payloadPath)
} else {
    @('-3', $worker, 'run', '--payload', $payloadPath)
}

Start-Process -WindowStyle Hidden -FilePath $python -ArgumentList $arguments -WorkingDirectory $root
Add-AutocutLog "Auto-start monitor dijalankan dari setting tersimpan. TV=$targetLabel, tanggal=$($payload.monitor_dates)"
