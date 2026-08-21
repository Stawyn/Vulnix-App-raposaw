@echo off
setlocal EnableExtensions

if not defined VULNIX_ROOT (
  for %%I in ("%~dp0..") do set "VULNIX_ROOT=%%~fI\"
)

set "ARGS="

:parse
if "%~1"=="" goto run
if /I "%~1"=="--deep" (
  set "ARGS=%ARGS% -Deep"
  shift
  goto parse
)
if /I "%~1"=="deep" (
  set "ARGS=%ARGS% -Deep"
  shift
  goto parse
)
if /I "%~1"=="--package" (
  set "ARGS=%ARGS% -Package"
  shift
  goto parse
)
if /I "%~1"=="package" (
  set "ARGS=%ARGS% -Package"
  shift
  goto parse
)
if /I "%~1"=="--quick" (
  set "ARGS=%ARGS% -Quick"
  shift
  goto parse
)
if /I "%~1"=="quick" (
  set "ARGS=%ARGS% -Quick"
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
echo   scripts\clean-cache.bat            preparar pasta para outro PC (padrao)
echo   scripts\clean-cache.bat --package  preparar para ZIP (mantem build e banco)
echo   scripts\clean-cache.bat --quick    so caches Laravel/Python rapidos
echo   scripts\clean-cache.bat --deep     apaga dependencias e ferramentas
echo   scripts\clean-cache.bat --dry-run  simula sem apagar
endlocal & exit /b 1

:run
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%VULNIX_ROOT%scripts\lib\Clean-Cache.ps1" %ARGS%
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
