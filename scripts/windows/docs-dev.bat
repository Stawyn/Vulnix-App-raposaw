@echo off
setlocal
for %%I in ("%~dp0..\..") do set "ROOT=%%~fI\"
set "DOCS_DIR=%ROOT%vulnix-docs"
set "NPM=%ROOT%.build\tools\node\npm.cmd"

echo [DOCS] Preparando documentacao em http://localhost:3003/
echo.

if not exist "%NPM%" (
  echo [DOCS] Node portatil nao encontrado. Preparando ferramentas primeiro...
  call "%ROOT%scripts\windows\bootstrap-build.bat"
  if errorlevel 1 exit /b 1
)

if not exist "%DOCS_DIR%\package.json" (
  echo [ERRO] Pasta da documentacao nao encontrada: %DOCS_DIR%
  exit /b 1
)

set "PATH=%ROOT%.build\tools\node;%PATH%"
set "NPM_CONFIG_CACHE=%ROOT%.build\npm-cache"
set "NPM_CONFIG_UPDATE_NOTIFIER=false"

cd /d "%DOCS_DIR%"

if not exist "node_modules\.bin\docusaurus.cmd" (
  echo [DOCS] Dependencias da documentacao nao encontradas. Instalando...
  call "%NPM%" install
  if errorlevel 1 exit /b 1
)

echo [DOCS] Servidor iniciado. Abra no navegador:
echo        http://localhost:3003/
echo.
echo [DOCS] Para parar a documentacao, pressione Ctrl+C nesta janela.
echo.

call "%NPM%" run start -- --host 127.0.0.1 --port 3003
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
