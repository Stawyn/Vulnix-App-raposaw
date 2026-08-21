@echo off
setlocal
for %%I in ("%~dp0..") do set "ROOT=%%~fI\"
if "%~1"=="" (
  powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%ROOT%scripts\lib\Show-Documentation.ps1"
) else (
  powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%ROOT%scripts\lib\Show-Documentation.ps1" -Document "%~1"
)
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
