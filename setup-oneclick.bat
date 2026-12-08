@echo off
title ANGIN SURGA ONE-CLICK SETUP
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0infra\setup-oneclick.ps1"
pause
