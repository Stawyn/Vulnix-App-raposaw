@echo off
setlocal EnableExtensions

if not defined VULNIX_ROOT (
  for %%I in ("%~dp0..\..") do set "VULNIX_ROOT=%%~fI\"
)

set "ARGS="

:parse
if "%~1"=="" goto run
if /I "%~1"=="--deep" (
  set "ARGS=%ARGS% -Deep"
  shift
  goto parse
)
if /I "%~1"=="/deep" (
  set "ARGS=%ARGS% -Deep"
  shift
  goto parse
)
if /I "%~1"=="deep" (
  set "ARGS=%ARGS% -Deep"
  shift
  goto parse
)
if /I "%~1"=="--dry-run" (
  set "ARGS=%ARGS% -DryRun"
  shift
  goto parse
)
if /I "%~1"=="/dry-run" (
  set "ARGS=%ARGS% -DryRun"
  shift
  goto parse
)

echo Uso:
echo   .\vulnix.bat
echo   scripts\windows\clean-cache.bat --deep
echo   scripts\windows\clean-cache.bat --dry-run
echo   scripts\windows\clean-cache.bat --deep --dry-run
endlocal & exit /b 1

:run
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%VULNIX_ROOT%packaging\windows\Clean-Cache.ps1" %ARGS%
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
