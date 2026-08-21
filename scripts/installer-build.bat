@echo off
setlocal
for %%I in ("%~dp0..") do set "ROOT=%%~fI\"
echo [INSTALLER] Usando o fluxo NSIS legado estabilizado em packaging\windows.
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%ROOT%packaging\windows\Build-NsisInstaller.ps1" -ProjectRoot "%ROOT:~0,-1%" %*
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
