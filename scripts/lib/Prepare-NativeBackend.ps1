param(
    [string]$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path
)

$ErrorActionPreference = "Stop"
$ProjectRoot = [System.IO.Path]::GetFullPath($ProjectRoot.Trim('"'))
$backendDir = Join-Path $ProjectRoot "Backend"
# onedir: PyInstaller gera uma pasta 'vulnix-api/' em vez de um .exe único
$backendDist     = Join-Path $ProjectRoot "dist\backend\vulnix-api"
$backendExe      = Join-Path $backendDist "vulnix-api.exe"
$nativeBackendDir = Join-Path $ProjectRoot "frontend\extras\backend"
$bundledPythonExe = Join-Path $ProjectRoot ".build\tools\python\python.exe"
$pythonExe = if (Test-Path -LiteralPath $bundledPythonExe) { $bundledPythonExe } else { "python" }

$inputs = @(
    (Join-Path $backendDir "app"),
    (Join-Path $backendDir "Tools_bin"),
    (Join-Path $backendDir "requirements.txt"),
    (Join-Path $PSScriptRoot "Build-Backend.ps1"),
    (Join-Path $PSScriptRoot "vulnix-api.spec")
)

$newestInput = Get-ChildItem -LiteralPath $inputs -Recurse -Force -ErrorAction SilentlyContinue |
    Sort-Object LastWriteTime -Descending |
    Select-Object -First 1

$needsBuild = -not (Test-Path -LiteralPath $backendExe)
if (-not $needsBuild -and $newestInput) {
    $needsBuild = (Get-Item -LiteralPath $backendExe).LastWriteTime -lt $newestInput.LastWriteTime
}

if ($needsBuild) {
    Write-Host "[SETUP] Gerando backend Python portatil..."
    # Passa o OutputDir como pai — PyInstaller cria 'vulnix-api/' dentro dele
    $distParent = Join-Path $ProjectRoot "dist\backend"
    & (Join-Path $PSScriptRoot "Build-Backend.ps1") -Python $pythonExe -OutputDir $distParent
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
} else {
    Write-Host "[OK] Backend Python portatil ja esta atualizado."
}

if (-not (Test-Path -LiteralPath $backendExe)) {
    Write-Host "[ERRO] Backend nao gerado: $backendExe"
    Write-Host "       Verifique o log em .build\logs\ para mais detalhes."
    exit 1
}

$resourceTest = Join-Path $ProjectRoot "scripts\test-packaged-backend-resources.ps1"
if (Test-Path -LiteralPath $resourceTest) {
    Write-Host "[TEST] Validando recursos e /health do backend compilado..."
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $resourceTest -ProjectRoot $ProjectRoot
    if ($LASTEXITCODE -ne 0) {
        throw "O backend compilado não passou na validação de recursos offline."
    }
}

# Copia a pasta inteira (onedir) para o pacote NativePHP
if (Test-Path -LiteralPath $nativeBackendDir) {
    Remove-Item -LiteralPath $nativeBackendDir -Recurse -Force
}
Copy-Item -LiteralPath $backendDist -Destination $nativeBackendDir -Recurse -Force
Write-Host "[OK] Backend (pasta onedir) copiado para o pacote NativePHP."
