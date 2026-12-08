@echo off
title ANGIN SURGA V2 SERVER
echo ==============================================
echo MENYALAKAN SERVER ANGIN SURGA V2...
echo ==============================================
cd /d "%~dp0"

:: Prepend portable node-bin to PATH if it exists
if exist "%~dp0node-bin\node.exe" (
    echo Menggunakan Node.js Portable Lokal...
    set "PATH=%~dp0node-bin;%PATH%"
    node server.js
) else (
    echo Menggunakan Node.js System...
    node server.js
)
pause
