@echo off
setlocal
cd /d "%~dp0"

net session >nul 2>&1
if not "%errorlevel%"=="0" (
    echo Membuka uninstaller sebagai Administrator...
    powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "Start-Process -FilePath '%~f0' -Verb RunAs"
    exit /b
)

echo Removing Angin Surga service-style auto-start...
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0infra\uninstall-service-autostart.ps1"
echo.
pause
