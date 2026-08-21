@echo off
setlocal
for %%I in ("%~dp0..\..") do set "ROOT=%%~fI\"
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%ROOT%packaging\windows\Desktop-Dev.ps1" -ProjectRoot "%ROOT:~0,-1%"
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
