@echo off
cd /d "%~dp0"
echo Installing Angin Surga auto-start entry...
powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "$startup=[Environment]::GetFolderPath('Startup'); $target=Join-Path $startup 'AnginSurgaAutoStart.vbs'; $script='CreateObject(""Wscript.Shell"").Run ""powershell.exe -NoProfile -ExecutionPolicy Bypass -File """"%~dp0infra\start-all.ps1"""""", 0, False'; Set-Content -LiteralPath $target -Value $script -Encoding ASCII; Write-Output $target"
echo.
echo Starting services now...
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0infra\start-all.ps1"
echo.
echo Done. Dashboard: http://127.0.0.1:8080
pause
