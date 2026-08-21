@echo off
setlocal
for %%I in ("%~dp0..\..") do set "ROOT=%%~fI\"
set "PYTHON=%ROOT%.build\tools\python\python.exe"
call "%ROOT%scripts\windows\bootstrap-build.bat"
if %ERRORLEVEL% neq 0 exit /b %ERRORLEVEL%

set "PATH=%ROOT%.build\tools\python;%PATH%"
cd /d "%ROOT%Backend"

"%PYTHON%" -c "import fastapi, uvicorn, sqlalchemy, requests, ipwhois, nmap, playwright" >nul 2>nul
if errorlevel 1 (
  echo [SETUP] Instalando dependencias Python do backend dev...
  "%PYTHON%" -m pip install -r requirements.txt --no-warn-script-location
  if errorlevel 1 exit /b 1
)

"%PYTHON%" -m uvicorn app.main:app --host 127.0.0.1 --port 8001 --reload
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
