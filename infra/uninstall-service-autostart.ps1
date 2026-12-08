$ErrorActionPreference = 'SilentlyContinue'

$root = Resolve-Path (Join-Path $PSScriptRoot '..')
$taskName = 'AnginSurgaBotService'

& schtasks.exe /End /TN $taskName | Out-Null
Start-Sleep -Seconds 2
& schtasks.exe /Delete /TN $taskName /F | Write-Output

Get-CimInstance Win32_Process |
    Where-Object { $_.CommandLine -like '*infra\service-autostart-host.ps1*' } |
    ForEach-Object { Stop-Process -Id $_.ProcessId -Force }

Remove-Item -LiteralPath (Join-Path $root 'storage\service-autostart.pid') -Force -ErrorAction SilentlyContinue

Write-Output "Service-style auto-start dihapus."
Write-Output "Kalau mau matikan proses bot yang sedang hidup, jalankan stop-angin-surga-laravel.bat."
