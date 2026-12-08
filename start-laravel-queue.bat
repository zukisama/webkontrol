@echo off
title ANGIN SURGA LARAVEL QUEUE
cd /d "%~dp0laravel"
echo Menyalakan Laravel queue worker ...
php artisan queue:work --tries=1 --timeout=900
pause
