<#
.SYNOPSIS
  Instala ou valida o pacote web portátil baseado no ZAP em backend/Tools_bin/owaspr/.

.DESCRIPTION
  O pacote atual é composto pelo launcher compatível do Vulnix e por uma pasta
  ZAP_* com o arquivo JAR e os recursos do motor. O instalador não procura nem
  copia arquivos de ferramentas de terceiros de uma pasta de desenvolvimento.

.EXAMPLE
  .\scripts\lib\Install-Owaspr.ps1

.EXAMPLE
  .\scripts\lib\Install-Owaspr.ps1 -SourceDir "C:\Pacotes\owaspr" -Force
#>
param(
    [string]$SourceDir = "",
    [switch]$Force
)

$ErrorActionPreference = "Stop"

$RootDir = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot "..\.."))
$DestDir = Join-Path $RootDir "backend\Tools_bin\owaspr"

if ([string]::IsNullOrWhiteSpace($SourceDir)) {
    $SourceDir = $DestDir
} else {
    $SourceDir = [System.IO.Path]::GetFullPath($SourceDir.Trim('"'))
}

function Write-Step([string]$Message) {
    Write-Host "[WEB] $Message"
}

function Get-ZapDirectory([string]$DirectoryPath) {
    if (-not (Test-Path -LiteralPath $DirectoryPath -PathType Container)) {
        return $null
    }

    return Get-ChildItem -LiteralPath $DirectoryPath -Directory -Filter "ZAP_*" -ErrorAction SilentlyContinue |
        Where-Object {
            @(Get-ChildItem -LiteralPath $_.FullName -File -Filter "zap-*.jar" -ErrorAction SilentlyContinue).Count -gt 0
        } |
        Sort-Object Name |
        Select-Object -First 1
}

function Test-WebBundle([string]$DirectoryPath) {
    $launcher = Join-Path $DirectoryPath "owaspr_start_portable.py"
    $zapDirectory = Get-ZapDirectory $DirectoryPath
    if (-not (Test-Path -LiteralPath $launcher -PathType Leaf) -or -not $zapDirectory) {
        return $false
    }

    $text = Get-Content -LiteralPath $launcher -Raw -ErrorAction SilentlyContinue
    return $text -match "API_PORT\s*=\s*1337" -and $text -match "ZAP_JAR"
}

if (-not (Test-Path -LiteralPath $SourceDir -PathType Container)) {
    throw "Pacote web não encontrado: $SourceDir"
}

if (([System.IO.Path]::GetFullPath($SourceDir)).TrimEnd('\') -eq
    ([System.IO.Path]::GetFullPath($DestDir)).TrimEnd('\') -and
    (Test-WebBundle $DestDir)) {
    Write-Step "Pacote web já está instalado e válido: $DestDir"
    exit 0
}

$sourceLauncher = Join-Path $SourceDir "owaspr_start_portable.py"
$sourceZapDirectory = Get-ZapDirectory $SourceDir
if (-not (Test-Path -LiteralPath $sourceLauncher -PathType Leaf) -or -not $sourceZapDirectory) {
    throw "Pacote web incompleto: esperados o launcher owaspr_start_portable.py e uma pasta ZAP_* com zap-*.jar em $SourceDir"
}

$sourceText = Get-Content -LiteralPath $sourceLauncher -Raw
if ($sourceText -notmatch "API_PORT\s*=\s*1337" -or $sourceText -notmatch "ZAP_JAR") {
    throw "Launcher web incompatível com o contrato local do Vulnix: $sourceLauncher"
}

New-Item -ItemType Directory -Path $DestDir -Force | Out-Null

if ($Force) {
    foreach ($legacyPath in @(
        (Join-Path $DestDir "engine.jar"),
        (Join-Path $DestDir "loader"),
        (Join-Path $DestDir "rest_api_config.json"),
        (Join-Path $DestDir "owaspr_license.reg"),
        (Join-Path $DestDir "burp_start_portable.py"),
        (Join-Path $DestDir "Dr-FarFar.jar"),
        (Join-Path $DestDir "Config.Dr-FarFar")
    )) {
        if (Test-Path -LiteralPath $legacyPath) {
            Remove-Item -LiteralPath $legacyPath -Recurse -Force
            Write-Step "Removido artefato legado: $(Split-Path $legacyPath -Leaf)"
        }
    }
}

Copy-Item -LiteralPath $sourceLauncher -Destination (Join-Path $DestDir "owaspr_start_portable.py") -Force
$destinationZapDirectory = Join-Path $DestDir $sourceZapDirectory.Name
if ($Force -and (Test-Path -LiteralPath $destinationZapDirectory)) {
    Remove-Item -LiteralPath $destinationZapDirectory -Recurse -Force
}
Copy-Item -LiteralPath $sourceZapDirectory.FullName -Destination $destinationZapDirectory -Recurse -Force

if (-not (Test-WebBundle $DestDir)) {
    throw "Falha ao validar o pacote web instalado em $DestDir"
}

Write-Step "Pacote web instalado em $DestDir"
Write-Step "Launcher: $(Join-Path $DestDir 'owaspr_start_portable.py')"
Write-Step "Motor: $($sourceZapDirectory.Name)"
Write-Step "OK"
