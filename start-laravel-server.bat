@echo off
title ANGIN SURGA LARAVEL SERVER
cd /d "%~dp0"
echo Menyalakan Caddy + php-cgi untuk Laravel dashboard di http://127.0.0.1:8080 ...
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0infra\start-all.ps1"
pause
