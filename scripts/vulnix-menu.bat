@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0vulnix-menu.ps1" %*
exit /b %ERRORLEVEL%
