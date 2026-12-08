$ErrorActionPreference = 'SilentlyContinue'

$patterns = @(
    '*infra\service-autostart-host.ps1*',
    '*infra\watchdog.ps1*',
    '*tools\caddy\caddy.exe*',
    '*php-cgi.exe*-b*127.0.0.1:90*',
    '*angin-surga-web-v2*artisan*serve*',
    '*artisan*queue:work*',
    '*angin-surga-web-v2*artisan*queue:work*',
    '*angin-surga-web-v2\baileys-service*src/index.js*'
)

$taskName = 'AnginSurgaBotService'
schtasks.exe /End /TN $taskName | Out-Null

# Hentikan watchdog & service host terlebih dahulu agar tidak langsung menyalakan ulang port
foreach ($pattern in $patterns) {
    Get-CimInstance Win32_Process |
        Where-Object { $_.CommandLine -like $pattern } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -Force }
}

Start-Sleep -Milliseconds 300

$ports = @(8080, 8182, 9000, 9001, 9002, 9003, 9010, 9011, 9012, 9013)

foreach ($port in $ports) {
    Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue |
        Select-Object -ExpandProperty OwningProcess -Unique |
        ForEach-Object { Stop-Process -Id $_ -Force }
}

foreach ($pattern in $patterns) {
    Get-CimInstance Win32_Process |
        Where-Object { $_.CommandLine -like $pattern } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -Force }
}

Write-Output 'Angin Surga services stopped.'
