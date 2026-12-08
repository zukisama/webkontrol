@echo off
setlocal enabledelayedexpansion
title ANGIN SURGA V2 - INSTALLER
cd /d "%~dp0"

echo =======================================================
echo        ANGIN SURGA V2 - INSTALLER ^& MIGRATOR
echo =======================================================
echo.

:: Check if node-bin already exists
if exist "node-bin\node.exe" (
    echo [INFO] Node.js Portable terdeteksi di folder node-bin.
    set "USE_LOCAL=1"
    goto :npm_install
)

:: Check if system node exists
where node >nul 2>nul
if %errorlevel% equ 0 (
    echo [INFO] Node.js System terdeteksi di PC ini.
    node -v
    echo.
    echo Pilihan instalasi:
    echo [1] Download dan gunakan Node.js Portable ^(Rekomendasi untuk migrasi mudah^)
    echo [2] Gunakan Node.js System yang sudah terpasang
    echo.
    set /p choice="Pilih opsi (1 atau 2, default 1): "
    if "!choice!"=="2" (
        set "USE_LOCAL=0"
        goto :npm_install
    )
)

:download_node
echo.
echo =======================================================
echo Mendownload Node.js Portable (LTS v20)...
echo =======================================================
:: Download and extract using PowerShell
powershell -NoProfile -ExecutionPolicy Bypass -Command "[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12; Write-Host 'Mulai mengunduh Node.js...' -ForegroundColor Cyan; $url = 'https://nodejs.org/dist/v20.15.0/node-v20.15.0-win-x64.zip'; $zipFile = Join-Path $pwd 'node-portable.zip'; Invoke-WebRequest -Uri $url -OutFile $zipFile; Write-Host 'Mengekstrak file zip...' -ForegroundColor Cyan; Expand-Archive -Path $zipFile -DestinationPath $pwd; Write-Host 'Merapikan folder...' -ForegroundColor Cyan; if (Test-Path 'node-bin') { Remove-Item -Recurse -Force 'node-bin' }; Rename-Item -Path 'node-v20.15.0-win-x64' -NewName 'node-bin'; Remove-Item -Path $zipFile; Write-Host 'Node.js Portable sukses dipasang!' -ForegroundColor Green;"

if not exist "node-bin\node.exe" (
    echo.
    echo [ERROR] Gagal mendownload atau mengekstrak Node.js Portable!
    echo Silakan periksa koneksi internet Anda atau coba lagi.
    pause
    exit /b 1
)
set "USE_LOCAL=1"

:npm_install
echo.
echo =======================================================
echo Menginstall Library Dependencies (npm install)...
echo =======================================================
echo.

if "%USE_LOCAL%"=="1" (
    echo Menambahkan node-bin ke PATH sementara...
    set "PATH=%~dp0node-bin;%PATH%"
    call "%~dp0node-bin\npm.cmd" install
) else (
    call npm install
)

echo.
if %errorlevel% equ 0 (
    echo =======================================================
    echo INSTALASI SELESAI DENGAN SUKSES!
    echo =======================================================
    echo Anda sekarang bisa menjalankan server menggunakan:
    echo start-angin-surga.bat
    echo =======================================================
) else (
    echo =======================================================
    echo [WARNING] Terjadi kesalahan saat instalasi library.
    echo Silakan periksa log di atas.
    echo =======================================================
)
pause
