@echo off
setlocal EnableDelayedExpansion
chcp 65001 >nul 2>nul

set "ROOT=%~dp0..\.."
set "PS1=%ROOT%\packaging\windows\Build-NsisInstaller.ps1"
set "OUTDIR=%ROOT%\dist\windows"

echo.
echo   Gerando Instalador Vulnix (NSIS - padrao Windows)
echo   -------------------------------------------------------

if not exist "%PS1%" (
    echo.
    echo   [ERRO] Script nao encontrado: %PS1%
    exit /b 1
)

powershell -NoProfile -ExecutionPolicy Bypass -File "%PS1%"
if !ERRORLEVEL! neq 0 (
    echo.
    echo   [ERRO] Build do instalador falhou.
    exit /b 1
)

echo.
for %%F in ("%OUTDIR%\*-setup.exe") do (
    echo   Arquivo: %%F
    echo.
    explorer /select,"%%F"
    goto :done
)
:done

endlocal
exit /b 0
