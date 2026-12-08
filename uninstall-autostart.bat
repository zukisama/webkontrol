@echo off
cd /d "%~dp0"
echo Removing Angin Surga auto-start entry...
powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "$target=Join-Path ([Environment]::GetFolderPath('Startup')) 'AnginSurgaAutoStart.vbs'; if(Test-Path $target){ Remove-Item -LiteralPath $target -Force; Write-Output 'Removed: '+$target } else { Write-Output 'Auto-start entry not found.' }"
echo.
echo Auto-start removed.
pause
