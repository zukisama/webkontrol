$ErrorActionPreference = 'SilentlyContinue'

function Port-Line([int] $port, [string] $name) {
    $conn = Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($conn) {
        $proc = Get-Process -Id $conn.OwningProcess -ErrorAction SilentlyContinue
        return "[OK] $name port $port PID $($conn.OwningProcess) $($proc.ProcessName)"
    }
    return "[OFF] $name port $port tidak listen"
}

Write-Output (Port-Line 8080 'Dashboard/Caddy')
foreach ($port in @(9010, 9011, 9012, 9013)) {
    Write-Output (Port-Line $port 'PHP FastCGI')
}
Write-Output (Port-Line 8182 'Baileys WA')

$queue = Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -like '*artisan*queue:work*' } | Select-Object -First 1
if ($queue) {
    Write-Output "[OK] Laravel Queue Worker PID $($queue.ProcessId)"
} else {
    Write-Output '[OFF] Laravel Queue Worker tidak ditemukan'
}

$watchdog = Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -like '*infra\watchdog.ps1*' } | Select-Object -First 1
if ($watchdog) {
    Write-Output "[OK] Watchdog PID $($watchdog.ProcessId)"
} else {
    Write-Output '[OFF] Watchdog tidak ditemukan'
}

$autocutPidPath = Join-Path (Resolve-Path (Join-Path $PSScriptRoot '..')) 'storage\gdrive_autocut.pid'
if (Test-Path $autocutPidPath) {
    $autocutPid = [int]((Get-Content -Raw -LiteralPath $autocutPidPath).Trim())
    $autocutProcess = Get-Process -Id $autocutPid -ErrorAction SilentlyContinue
    if ($autocutProcess) {
        Write-Output "[OK] Auto Cut GDrive Worker PID $autocutPid"
    } else {
        Write-Output "[OFF] Auto Cut GDrive PID stale $autocutPid"
    }
} else {
    Write-Output '[OFF] Auto Cut GDrive Worker tidak berjalan'
}

$gdriveConfigPath = Join-Path (Resolve-Path (Join-Path $PSScriptRoot '..')) 'gdrive_config.json'
if (Test-Path $gdriveConfigPath) {
    try {
        $gdriveConfig = Get-Content -Raw -LiteralPath $gdriveConfigPath | ConvertFrom-Json
        $monitorMode = 0
        if (($gdriveConfig.PSObject.Properties.Name -contains 'monitor_mode') -and $null -ne $gdriveConfig.monitor_mode) {
            $monitorMode = [int]$gdriveConfig.monitor_mode
        }
        $autoMonitor = if ($monitorMode -eq 1) { 'aktif' } else { 'nonaktif' }
        $monitorAllTvs = 0
        if (($gdriveConfig.PSObject.Properties.Name -contains 'monitor_all_tvs') -and $null -ne $gdriveConfig.monitor_all_tvs) {
            $monitorAllTvs = [int]$gdriveConfig.monitor_all_tvs
        }
        $targetTv = if ($monitorAllTvs -eq 1) { 'Semua TV' } else { [string]$gdriveConfig.selected_tv }
        $dates = ''
        if (($gdriveConfig.PSObject.Properties.Name -contains 'monitor_dates') -and $null -ne $gdriveConfig.monitor_dates) {
            $dates = [string]$gdriveConfig.monitor_dates
        }
        Write-Output "[AUTO CUT] Auto monitor tersimpan: $autoMonitor | TV: $targetTv | Tanggal: $dates"
    } catch {
        Write-Output '[AUTO CUT] Config GDrive tidak valid'
    }
}

$serviceHost = Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -like '*infra\service-autostart-host.ps1*' } | Select-Object -First 1
if ($serviceHost) {
    Write-Output "[OK] Service Auto-start Host PID $($serviceHost.ProcessId)"
} else {
    Write-Output '[OFF] Service Auto-start Host tidak berjalan'
}

try {
    $task = Get-ScheduledTask -TaskName 'AnginSurgaBotService' -ErrorAction Stop
    $taskInfo = Get-ScheduledTaskInfo -TaskName 'AnginSurgaBotService' -ErrorAction SilentlyContinue
    $lastRun = if ($taskInfo) { $taskInfo.LastRunTime } else { '-' }
    Write-Output "[TASK] AnginSurgaBotService $($task.State) LastRun $lastRun"
} catch {
    Write-Output '[TASK] AnginSurgaBotService belum terpasang'
}

try {
    $status = Invoke-RestMethod -Uri 'http://127.0.0.1:8080/api/wa/status' -TimeoutSec 15
    Write-Output "[WA] Status: $($status.status) Number: $($status.number)"
} catch {
    Write-Output "[WA] Tidak bisa membaca status dashboard: $($_.Exception.Message)"
}
