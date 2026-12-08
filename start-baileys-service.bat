@echo off
cd /d F:\angin-surga-laravel-baileys-portable

echo [Angin Surga] Membersihkan trigger/result lama...
del /q "storage\folder-picker-trigger.json" 2>nul
del /q "storage\folder-picker-result.json" 2>nul

echo [Angin Surga] Starting folder picker watcher...
start "" powershell.exe -NoProfile -STA -ExecutionPolicy Bypass -File "tools\folder-picker-watcher.ps1"

echo [Angin Surga] Starting baileys service...
cd baileys-service
node src/index.js
pause
