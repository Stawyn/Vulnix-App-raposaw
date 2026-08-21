@echo off
setlocal
for %%I in ("%~dp0..\..") do set "ROOT=%%~fI\"
set "PROJECT_ROOT=%ROOT:~0,-1%"
set "PHP=%ROOT%.build\tools\php\php.exe"
set "PHPDIR=%ROOT%.build\tools\php"
set "PHPINI=%PHPDIR%\php.ini"
set "LARAVEL_VENDOR=%ROOT%frontend\vendor\autoload.php"
set "ELECTRON_DIR=%ROOT%frontend\vendor\nativephp\desktop\resources\electron"
set "NATIVEPHP_WINDOWS_SIGN=false"
set "NATIVEPHP_WINDOWS_TARGET=dir"
call "%ROOT%scripts\windows\bootstrap-build.bat"
if %ERRORLEVEL% neq 0 exit /b %ERRORLEVEL%
set "PHPRC=%PHPDIR%"
set "PATH=%ROOT%.build\tools\php;%ROOT%.build\tools\composer;%ROOT%.build\tools\node;%ROOT%.build\tools\python;%PATH%"
set "COMPOSER_HOME=%ROOT%.build\composer-home"
set "COMPOSER_CACHE_DIR=%ROOT%.build\composer-cache"
set "NPM_CONFIG_CACHE=%ROOT%.build\npm-cache"
set "NPM_CONFIG_UPDATE_NOTIFIER=false"
call "%ROOT%scripts\windows\ensure-laravel-env.bat"
if %ERRORLEVEL% neq 0 exit /b %ERRORLEVEL%
cd /d "%ROOT%frontend"
if not exist "node_modules\.bin\vite.cmd" (
  echo [SETUP] Instalando dependencias frontend do Laravel...
  call "%ROOT%.build\tools\node\npm.cmd" install
  if errorlevel 1 exit /b 1
)
echo [BUILD] Compilando assets frontend do Laravel...
call "%ROOT%.build\tools\node\npm.cmd" run build
if errorlevel 1 exit /b 1
if not exist "public\build\manifest.json" (
  echo [ERRO] Vite manifest nao foi gerado em frontend\public\build\manifest.json.
  exit /b 1
)
call powershell -NoProfile -ExecutionPolicy Bypass -File "%ROOT%packaging\windows\Prepare-NativeBackend.ps1" -ProjectRoot "%PROJECT_ROOT%"
if %ERRORLEVEL% neq 0 exit /b %ERRORLEVEL%
if not exist "%LARAVEL_VENDOR%" (
  echo [SETUP] Dependencias PHP do Laravel nao encontradas. Preparando automaticamente...
  call "%ROOT%scripts\windows\nativephp-prepare.bat"
  if errorlevel 1 exit /b 1
)
if not exist "%ELECTRON_DIR%\package.json" (
  echo [SETUP] NativePHP Electron nao encontrado. Preparando automaticamente...
  call "%ROOT%scripts\windows\nativephp-prepare.bat"
  if errorlevel 1 exit /b 1
)
if not exist "%ELECTRON_DIR%\package.json" (
  echo [ERRO] NativePHP Electron ainda nao foi encontrado depois do preparo.
  exit /b 1
)
if not exist "%ELECTRON_DIR%\node_modules\.bin\cross-env.cmd" (
  echo [SETUP] Instalando dependencias internas do NativePHP Electron...
  cd /d "%ELECTRON_DIR%"
  call "%ROOT%.build\tools\node\npm.cmd" install
  if errorlevel 1 exit /b 1
)
if not exist "%ELECTRON_DIR%\node_modules\.bin\cross-env.cmd" (
  echo [ERRO] A dependencia cross-env ainda nao foi instalada. Rode .\vulnix.bat e escolha a opcao 4 novamente, ou veja o log do npm em .build\npm-cache.
  exit /b 1
)
call powershell -NoProfile -ExecutionPolicy Bypass -File "%ROOT%packaging\windows\Patch-NativeElectronBuilder.ps1" -ProjectRoot "%PROJECT_ROOT%"
if %ERRORLEVEL% neq 0 exit /b %ERRORLEVEL%
set "PATH=%ELECTRON_DIR%\node_modules\.bin;%PATH%"
cd /d "%ROOT%frontend"
if not exist "%ROOT%.build\logs" mkdir "%ROOT%.build\logs"
echo [BUILD] Log de saida em %ROOT%.build\logs\
"%PHP%" -c "%PHPINI%" artisan native:build win x64 --no-interaction
set "EXIT_CODE=%ERRORLEVEL%"
if not "%EXIT_CODE%"=="0" (
  endlocal & exit /b %EXIT_CODE%
)
if not exist "%ROOT%frontend\nativephp\electron\dist\win-unpacked\vulnix.exe" (
  echo [ERRO] Build NativePHP nao gerou win-unpacked\vulnix.exe.
  endlocal & exit /b 1
)
if exist "%ROOT%frontend\nativephp\electron\dist\Vulnix 1.0.0.exe" (
  del /f /q "%ROOT%frontend\nativephp\electron\dist\Vulnix 1.0.0.exe"
)
del /f /q "%ROOT%frontend\nativephp\electron\dist\Vulnix-*-setup.exe" >nul 2>nul
del /f /q "%ROOT%frontend\nativephp\electron\dist\*.blockmap" >nul 2>nul
if not exist "%ROOT%dist\windows" mkdir "%ROOT%dist\windows"
echo [ZIP] Gerando pacote portatil em ZIP...
powershell -NoProfile -ExecutionPolicy Bypass -File "%ROOT%packaging\windows\New-ZipArchive.ps1" -SourceDirectory "%ROOT%frontend\nativephp\electron\dist\win-unpacked" -DestinationPath "%ROOT%dist\windows\Vulnix-1.0.0-portable.zip"
set "EXIT_CODE=%ERRORLEVEL%"
if "%EXIT_CODE%"=="0" (
  echo.
  echo  ==============================================
  echo   Pacote portatil gerado com sucesso:
  echo   %ROOT%dist\windows\Vulnix-1.0.0-portable.zip
  echo.
  echo   Extraia em qualquer pasta em qualquer PC.
  echo   Execute vulnix.exe para abrir o app.
  echo   Scans de rede precisam do Npcap instalado:
  echo   https://npcap.com
  echo  ==============================================
  echo.
)
endlocal & exit /b %EXIT_CODE%
