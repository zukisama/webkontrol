@echo off
title ANGIN SURGA LARAVEL + BAILEYS
cd /d "%~dp0"
echo Menyalakan Angin Surga via Caddy + php-cgi + Laravel Queue + Baileys...
echo.
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0infra\start-all.ps1"
echo.
echo Dashboard: http://127.0.0.1:8080 (atau http://10.3.40.140:8080)
echo Scan QR dari dashboard browser kalau belum login.
pause
