# Inicia o Assistente Vulnix usando o Python portatil quando disponivel.
Set-Location $PSScriptRoot

$projectRoot = Resolve-Path (Join-Path $PSScriptRoot "..")
$portableRoot = $env:VULNIX_PORTABLE_ROOT
$portablePython = if ($portableRoot) { Join-Path $portableRoot "runtime\python\python.exe" } else { "" }
$buildPython = Join-Path $projectRoot ".build\tools\python\python.exe"
$python = if ($portablePython -and (Test-Path -LiteralPath $portablePython)) {
    $portablePython
} elseif (Test-Path -LiteralPath $buildPython) {
    $buildPython
} else {
    "python"
}

Write-Host "`n  Vulnix Chatbots - dev server" -ForegroundColor Cyan
Write-Host "  http://localhost:5050`n" -ForegroundColor Green
& $python app.py
