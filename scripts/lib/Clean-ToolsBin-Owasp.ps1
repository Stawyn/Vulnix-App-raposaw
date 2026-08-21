<#
.SYNOPSIS
  Remove utilitarios e artefatos nao usados pelo runtime Vulnix em Tools_bin/owasp.
#>
param(
    [switch]$ClearTempScans
)

$ErrorActionPreference = "Stop"
$RootDir = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot "..\.."))
$OwaspDir = Join-Path $RootDir "backend\Tools_bin\owasp"

if (-not (Test-Path -LiteralPath $OwaspDir)) {
    throw "Pasta owasp nao encontrada: $OwaspDir"
}

$JunkFiles = @(
    "check_scan.py",
    "export_vulns.py",
    "dashboard.html",
    "vuln_export.csv",
    "vuln_export.html",
    "ACUNETIX.bat"
)

foreach ($name in $JunkFiles) {
    $path = Join-Path $OwaspDir $name
    if (Test-Path -LiteralPath $path) {
        Remove-Item -LiteralPath $path -Force
        Write-Host "[OWASP] Removido: $name"
    }
}

$pycache = Join-Path $OwaspDir "__pycache__"
if (Test-Path -LiteralPath $pycache) {
    Remove-Item -LiteralPath $pycache -Recurse -Force
    Write-Host "[OWASP] Removido: __pycache__"
}

if ($ClearTempScans) {
    $tempRoot = Join-Path $OwaspDir "data\shared\temp"
    if (Test-Path -LiteralPath $tempRoot) {
        Get-ChildItem -LiteralPath $tempRoot -Directory -ErrorAction SilentlyContinue |
            Remove-Item -Recurse -Force -ErrorAction SilentlyContinue
        Write-Host "[OWASP] Temp de varreduras limpo em data/shared/temp"
    }
}

Write-Host "[OWASP] Limpeza concluida em $OwaspDir"
