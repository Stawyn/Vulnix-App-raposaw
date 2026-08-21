@echo off
setlocal EnableExtensions

for %%I in ("%~dp0..") do set "ROOT=%%~fI\"
set "ACTION=%~1"
if not defined ACTION set "ACTION=status"

set "ARGS=-Action %ACTION%"
if /I "%~2"=="--core" set "ARGS=%ARGS% -CoreOnly"
if /I "%~2"=="--force" set "ARGS=%ARGS% -Force"
if /I "%~3"=="--core" set "ARGS=%ARGS% -CoreOnly"
if /I "%~3"=="--force" set "ARGS=%ARGS% -Force"

if /I not "%ACTION%"=="status" if /I not "%ACTION%"=="pack" if /I not "%ACTION%"=="restore" (
  echo Uso:
  echo   scripts\build-runtime.bat status
  echo   scripts\build-runtime.bat pack
  echo   scripts\build-runtime.bat pack --core
  echo   scripts\build-runtime.bat restore [--force]
  endlocal & exit /b 1
)

powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%ROOT%scripts\lib\BuildRuntimeBundle.ps1" %ARGS%
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
