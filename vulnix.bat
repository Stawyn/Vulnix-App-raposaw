@echo off
setlocal EnableExtensions
cd /d "%~dp0"

set "ROOT=%~dp0"
rem Usa o menu canonico; o caminho windows permanece como fallback para pacotes antigos.
set "SCRIPT=%ROOT%scripts\vulnix-menu.ps1"
if not exist "%SCRIPT%" set "SCRIPT=%ROOT%scripts\windows\vulnix-menu.ps1"

if not exist "%SCRIPT%" (
  echo [ERRO] Menu nao encontrado:
  echo   %SCRIPT%
  echo.
  pause
  exit /b 1
)

if defined WT_SESSION goto :run

where.exe wt.exe >nul 2>nul
if not errorlevel 1 (
  wt.exe --title "Vulnix Toolkit" powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%SCRIPT%" %*
  if not errorlevel 1 (
    endlocal & exit /b 0
  )
)

:run
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%SCRIPT%" %*
set "EC=%ERRORLEVEL%"
if not "%EC%"=="0" (
  echo.
  echo [ERRO] Menu encerrou com codigo %EC%.
  pause
)
endlocal & exit /b %EC%
