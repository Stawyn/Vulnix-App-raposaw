@echo off
setlocal
for %%I in ("%~dp0..") do set "ROOT=%%~fI\"
set "PYTHON=%ROOT%.build\tools\python\python.exe"
call "%ROOT%scripts\bootstrap-build.bat"
if %ERRORLEVEL% neq 0 exit /b %ERRORLEVEL%

set "PATH=%ROOT%.build\tools\python;%PATH%"
set "PLAYWRIGHT_BROWSERS_PATH=%ROOT%.build\playwright-browsers"
if not exist "%PLAYWRIGHT_BROWSERS_PATH%" mkdir "%PLAYWRIGHT_BROWSERS_PATH%"
cd /d "%ROOT%backend"

"%PYTHON%" -c "import fastapi, uvicorn, sqlalchemy, requests, ipwhois, playwright, google.genai" >nul 2>nul
if errorlevel 1 (
  echo [SETUP] Instalando dependencias Python do backend dev...
  "%PYTHON%" -m pip install -r requirements.txt --no-warn-script-location
  if errorlevel 1 exit /b 1
)

"%PYTHON%" -c "import playwright" >nul 2>nul
if not errorlevel 1 (
  echo [SETUP] Verificando Chromium do Playwright para snapshots...
  "%PYTHON%" -m playwright install chromium
  if errorlevel 1 (
    echo [SETUP] Aviso: falha ao instalar Chromium do Playwright. Snapshots podem falhar.
  )
)

echo [SETUP] Liberando porta 8001 de instancias antigas do backend...
for /f "tokens=5" %%P in ('netstat -ano ^| findstr "127.0.0.1:8001" ^| findstr "LISTENING"') do (
  taskkill /F /PID %%P >nul 2>&1
)

"%PYTHON%" -m uvicorn app.main:app --host 127.0.0.1 --port 8001 --reload --reload-dir app --reload-dir scripts
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
