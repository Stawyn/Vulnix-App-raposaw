<#
.SYNOPSIS
  Baixa e instala nuclei.exe em backend/Tools_bin/nuclei/ (motor Exploits).

.DESCRIPTION
  Vulnix usa subprocess com o binario oficial empacotado (nao python-nmap / nuclei-sdk).
  Versao pinada em VERSION.txt para builds reproduziveis.

.EXAMPLE
  .\scripts\lib\Install-Nuclei.ps1
.EXAMPLE
  .\scripts\lib\Install-Nuclei.ps1 -Force
#>
param(
    [switch]$Force,
    [string]$Version = "v3.9.0"
)

$ErrorActionPreference = "Stop"

$RootDir = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot "..\.."))
$DestDir = Join-Path $RootDir "backend\Tools_bin\nuclei"
$DestExe = Join-Path $DestDir "nuclei.exe"
$VersionFile = Join-Path $DestDir "VERSION.txt"

function Write-Step([string]$Message) {
    Write-Host "[NUCLEI] $Message"
}

if ((Test-Path -LiteralPath $DestExe) -and (Test-Path -LiteralPath $VersionFile) -and -not $Force) {
    $installed = (Get-Content -LiteralPath $VersionFile -Raw).Trim()
    if ($installed -eq $Version) {
        Write-Step "Ja instalado ($Version): $DestExe"
        exit 0
    }
    Write-Step "Versao instalada ($installed) difere de $Version; atualizando..."
}

$tag = $Version.TrimStart("v")
$zipName = "nuclei_${tag}_windows_amd64.zip"
$downloadUrl = "https://github.com/projectdiscovery/nuclei/releases/download/$Version/$zipName"

$tempRoot = Join-Path ([System.IO.Path]::GetTempPath()) ("vulnix-nuclei-install-" + [Guid]::NewGuid().ToString("n"))
$zipPath = Join-Path $tempRoot $zipName
$extractDir = Join-Path $tempRoot "extract"

try {
    New-Item -ItemType Directory -Path $tempRoot -Force | Out-Null
    New-Item -ItemType Directory -Path $extractDir -Force | Out-Null
    New-Item -ItemType Directory -Path $DestDir -Force | Out-Null

    Write-Step "Baixando $downloadUrl ..."
    Invoke-WebRequest -Uri $downloadUrl -OutFile $zipPath -UseBasicParsing

    Write-Step "Extraindo..."
    Expand-Archive -LiteralPath $zipPath -DestinationPath $extractDir -Force

    $foundExe = Get-ChildItem -LiteralPath $extractDir -Filter "nuclei.exe" -Recurse -File | Select-Object -First 1
    if (-not $foundExe) {
        throw "nuclei.exe nao encontrado dentro do zip."
    }

    Copy-Item -LiteralPath $foundExe.FullName -Destination $DestExe -Force
    Set-Content -LiteralPath $VersionFile -Value $Version -Encoding ASCII -NoNewline

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    $versionOutput = (& $DestExe -version 2>&1 | Out-String).Trim()
    $ErrorActionPreference = $prevEap
    Write-Step "Instalado em $DestExe"
    if ($versionOutput) {
        Write-Step "Versao: $versionOutput"
    }
}
finally {
    if (Test-Path -LiteralPath $tempRoot) {
        Remove-Item -LiteralPath $tempRoot -Recurse -Force -ErrorAction SilentlyContinue
    }
}

if (-not (Test-Path -LiteralPath $DestExe)) {
    throw "Falha: $DestExe nao existe apos instalacao."
}

Write-Step "OK"
