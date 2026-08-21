@echo off
setlocal EnableExtensions

if not defined VULNIX_ROOT (
  for %%I in ("%~dp0..") do set "VULNIX_ROOT=%%~fI\"
)

set "ARGS="

:parse
if "%~1"=="" goto run
if /I "%~1"=="--skip-build" (
  set "ARGS=%ARGS% -SkipBuild"
  shift
  goto parse
)
if /I "%~1"=="--dry-run" (
  set "ARGS=%ARGS% -DryRun"
  shift
  goto parse
)

echo Uso:
echo   scripts\package-portable.bat              limpa, prepara e gera ZIP em dist\
echo   scripts\package-portable.bat --skip-build nao roda npm run build
echo   scripts\package-portable.bat --dry-run    simula sem alterar arquivos
endlocal & exit /b 1

:run
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%VULNIX_ROOT%scripts\lib\Package-Portable.ps1" %ARGS%
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
