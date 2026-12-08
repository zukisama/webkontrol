$ErrorActionPreference = 'SilentlyContinue'

$root = Resolve-Path (Join-Path $PSScriptRoot '..')
$startScript = Join-Path $root 'infra\start-all.ps1'
$storage = Join-Path $root 'storage'
$logPath = Join-Path $storage 'service-autostart.log'
$pidPath = Join-Path $storage 'service-autostart.pid'

New-Item -ItemType Directory -Force $storage | Out-Null

function Add-ServiceLog([string] $message) {
    $stamp = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
    Add-Content -LiteralPath $logPath -Value "[$stamp] $message"
}

$existingHost = Get-CimInstance Win32_Process |
    Where-Object {
        $_.ProcessId -ne $PID -and
        $_.CommandLine -like '*infra\service-autostart-host.ps1*'
    } |
    Select-Object -First 1

if ($existingHost) {
    Add-ServiceLog "Service host sudah berjalan pada PID $($existingHost.ProcessId). Instance baru keluar."
    exit 0
}

Set-Content -LiteralPath $pidPath -Value $PID -Encoding ASCII
Add-ServiceLog "Service host started. User=$env:USERNAME PID=$PID Root=$($root.Path)"

try {
    while ($true) {
        try {
            & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $startScript -NoWatchdog | Out-Null
        } catch {
            Add-ServiceLog "Restart check error: $($_.Exception.Message)"
        }

        Start-Sleep -Seconds 10
    }
} finally {
    Remove-Item -LiteralPath $pidPath -Force -ErrorAction SilentlyContinue
    Add-ServiceLog "Service host stopped."
}
