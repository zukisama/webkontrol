@echo off
title ANGIN SURGA V2 - PROJECT PACKER
cd /d "%~dp0"

echo =======================================================
echo        ANGIN SURGA V2 - PROJECT PACKER
echo =======================================================
echo.
echo Sedang mengompres proyek (mengecualikan node_modules, cache, auth)...
echo.

powershell -NoProfile -ExecutionPolicy Bypass -Command ^
    "$excludeList = @('node_modules', 'node-bin', '.wwebjs_auth', '.wwebjs_cache', '.git', '*.zip', 'pack-project.bat'); " ^
    "$tempDir = Join-Path $env:TEMP 'angin-surga-temp'; " ^
    "if (Test-Path $tempDir) { Remove-Item -Recurse -Force $tempDir }; " ^
    "New-Item -ItemType Directory -Path $tempDir | Out-Null; " ^
    "Get-ChildItem -Path . | Where-Object { $excludeList -notcontains $_.Name } | ForEach-Object { Copy-Item -Path $_.FullName -Destination $tempDir -Recurse -Force }; " ^
    "if (Test-Path 'angin-surga-web-v2.zip') { Remove-Item 'angin-surga-web-v2.zip' }; " ^
    "Compress-Archive -Path (Join-Path $tempDir '*') -DestinationPath 'angin-surga-web-v2.zip' -Force; " ^
    "Remove-Item -Path $tempDir -Recurse -Force; " ^
    "Write-Host 'Proyek berhasil di-pack ke angin-surga-web-v2.zip!' -ForegroundColor Green;"

echo.
if exist "angin-surga-web-v2.zip" (
    echo =======================================================
    echo BERHASIL! File zip dibuat di:
    echo %~dp0angin-surga-web-v2.zip
    echo =======================================================
) else (
    echo =======================================================
    echo [ERROR] Gagal membuat file zip!
    echo =======================================================
)
pause
