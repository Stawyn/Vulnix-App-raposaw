# Vulnix Chatbots — iniciar servidor
# Execute: .\start.ps1

$ErrorActionPreference = "Stop"
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$projectRoot = Resolve-Path (Join-Path $here "..")
$portableRoot = $env:VULNIX_PORTABLE_ROOT
$portablePython = if ($portableRoot) { Join-Path $portableRoot "runtime\python\python.exe" } else { "" }
$buildPython = Join-Path $projectRoot ".build\tools\python\python.exe"
$bootstrapPython = if ($portablePython -and (Test-Path -LiteralPath $portablePython)) {
    $portablePython
} elseif (Test-Path -LiteralPath $buildPython) {
    $buildPython
} else {
    "python"
}

Write-Host "`n  Vulnix Chatbots`n" -ForegroundColor Cyan

# Cria .env se nao existir
if (-not (Test-Path "$here\.env")) {
    Copy-Item "$here\.env.example" "$here\.env"
    Write-Host "  [!] Crie o arquivo .env e adicione sua GEMINI_API_KEY" -ForegroundColor Yellow
    Write-Host "      Obtencao da chave: https://aistudio.google.com/app/apikey`n" -ForegroundColor Yellow
}

# Instala dependencias se necessario
if (-not (Test-Path "$here\venv")) {
    Write-Host "  Criando ambiente virtual..." -ForegroundColor Gray
    & $bootstrapPython -m venv "$here\venv"
}

$pip = "$here\venv\Scripts\pip.exe"
$python = "$here\venv\Scripts\python.exe"

Write-Host "  Instalando dependencias..." -ForegroundColor Gray
& $pip install -r "$here\requirements.txt" -q

Write-Host "  Iniciando servidor em http://localhost:5050`n" -ForegroundColor Green
& $python "$here\app.py"
