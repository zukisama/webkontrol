$ErrorActionPreference = 'SilentlyContinue'

$root = Resolve-Path (Join-Path $PSScriptRoot '..')
$startScript = Join-Path $root 'infra\start-all.ps1'
$storage = Join-Path $root 'storage'
$logPath = Join-Path $storage 'watchdog.log'

New-Item -ItemType Directory -Force $storage | Out-Null

function Add-WatchdogLog([string] $message) {
    $stamp = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
    Add-Content -LiteralPath $logPath -Value "[$stamp] $message"
}

Add-WatchdogLog 'Watchdog started.'

while ($true) {
    try {
        & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $startScript -NoWatchdog | Out-Null
    } catch {
        Add-WatchdogLog "Restart check error: $($_.Exception.Message)"
    }

    Start-Sleep -Seconds 10
}
