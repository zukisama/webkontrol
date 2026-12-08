$ErrorActionPreference = 'Stop'

$root = Resolve-Path (Join-Path $PSScriptRoot '..')
$taskName = 'AnginSurgaBotService'
$hostScript = Join-Path $root 'infra\service-autostart-host.ps1'
$startupEntry = Join-Path ([Environment]::GetFolderPath('Startup')) 'AnginSurgaAutoStart.vbs'

if (-not (Test-Path $hostScript)) {
    throw "Service host script tidak ditemukan: $hostScript"
}

if (Test-Path $startupEntry) {
    Remove-Item -LiteralPath $startupEntry -Force
    Write-Output "Auto-start Startup folder lama dihapus: $startupEntry"
}

Write-Output "Menghentikan watchdog/host lama jika masih berjalan..."
Get-CimInstance Win32_Process |
    Where-Object {
        $_.CommandLine -like '*infra\watchdog.ps1*' -or
        $_.CommandLine -like '*infra\service-autostart-host.ps1*'
    } |
    ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }

$configPath = Join-Path $root 'gdrive_config.json'
if (Test-Path $configPath) {
    try {
        $config = Get-Content -Raw -LiteralPath $configPath | ConvertFrom-Json
        $monitorMode = 0
        if (($config.PSObject.Properties.Name -contains 'monitor_mode') -and $null -ne $config.monitor_mode) {
            $monitorMode = [int]$config.monitor_mode
        }
        if ($monitorMode -eq 1) {
            Remove-Item -LiteralPath (Join-Path $root 'storage\gdrive_autocut.stop') -Force -ErrorAction SilentlyContinue
            Write-Output 'Stop marker Auto Cut lama dihapus karena monitor tersimpan aktif.'
        }
    } catch {
        Write-Output "Config Auto Cut belum bisa dibaca: $($_.Exception.Message)"
    }
}

$taskAction = "powershell.exe -NoProfile -ExecutionPolicy Bypass -File `"$hostScript`""

Write-Output "Membuat Task Scheduler: $taskName"
& schtasks.exe /Create /TN $taskName /SC ONSTART /RU SYSTEM /RL HIGHEST /TR $taskAction /F | Write-Output
if ($LASTEXITCODE -ne 0) {
    throw "Gagal membuat Task Scheduler task. Pastikan installer dijalankan sebagai Administrator."
}

& schtasks.exe /Change /TN $taskName /ENABLE | Write-Output

Write-Output "Menjalankan service host sekarang..."
& schtasks.exe /Run /TN $taskName | Write-Output
Start-Sleep -Seconds 5

Write-Output ""
Write-Output "Service-style auto-start aktif."
Write-Output "Bot akan jalan saat Windows boot, walaupun user belum login."
Write-Output "Dashboard tetap dibuka dari: http://127.0.0.1:8080"
Write-Output ""
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $root 'infra\status.ps1')
