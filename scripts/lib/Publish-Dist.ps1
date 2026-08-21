<#
.SYNOPSIS
    Executa o build NativePHP e copia o output final para Nv/dist/windows/.

.DESCRIPTION
    1. Roda `php artisan native:build --no-interaction`
    2. Procura o artefato gerado em nativephp/electron/dist/
    3. Copia .exe, .zip e .yml para Nv/dist/windows/<versao>/
    4. Cria um link "latest" apontando para a versao mais recente

.PARAMETER SkipBuild
    Pula o build e apenas copia artefatos que ja existam em nativephp/electron/dist/.

.PARAMETER Version
    Sobrescreve a versao detectada automaticamente.

.EXAMPLE
    .\Publish-Dist.ps1
    .\Publish-Dist.ps1 -SkipBuild
    .\Publish-Dist.ps1 -Version "1.2.0"
#>

[CmdletBinding()]
param(
    [switch]$SkipBuild,
    [string]$Version = ""
)

$ErrorActionPreference = "Stop"

# ── Caminhos ────────────────────────────────────────────────────
$RootDir      = Resolve-Path (Join-Path $PSScriptRoot "..\..")
$LaravelDir   = Join-Path $RootDir "frontend"
$PhpExe       = Join-Path $RootDir ".build\tools\php\php.exe"
$PhpDir       = Split-Path -Parent $PhpExe
$PhpIni       = Join-Path $PhpDir "php.ini"
$ElectronDist = Join-Path $LaravelDir "nativephp\electron\dist"
$OutputRoot   = Join-Path $RootDir "dist\windows"

. (Join-Path $PSScriptRoot "VulnixConsole.ps1")

Write-VxBanner "Publicar Build"

# ── Verificar PHP ────────────────────────────────────────────────
Write-VxSection "FERRAMENTAS"
if (-not (Test-Path -LiteralPath $PhpExe)) {
    Write-VxError "PHP portatil nao encontrado em .build\tools\php\"
    Write-VxInfo  "Rode vulnix.bat -> [1] para baixar as ferramentas."
    exit 1
}
Write-VxOk "PHP OK" $PhpExe

# ── Build NativePHP ──────────────────────────────────────────────
if (-not $SkipBuild) {
    Write-VxSection "BUILD NATIVEPHP"
    Write-VxStep "Rodando php artisan native:build ..."

    $env:PHPRC = $PhpDir
    $env:PATH  = "$PhpDir;$env:PATH"

    Push-Location $LaravelDir
    try {
        & $PhpExe -c $PhpIni artisan native:build --no-interaction
        if ($LASTEXITCODE -ne 0) {
            throw "native:build falhou. Codigo: $LASTEXITCODE"
        }
        Write-VxOk "Build concluido"
    } finally {
        Pop-Location
    }
} else {
    Write-VxWarn "SkipBuild ativo — pulando native:build"
}

# ── Detectar artefatos ───────────────────────────────────────────
Write-VxSection "ARTEFATOS"

if (-not (Test-Path -LiteralPath $ElectronDist)) {
    Write-VxError "Pasta de saida nao encontrada: $ElectronDist"
    Write-VxInfo  "O build precisa ter rodado pelo menos uma vez."
    exit 1
}

# Procura .exe instalador, .zip portátil e .yml de atualização
$Artifacts = Get-ChildItem -Path $ElectronDist -Recurse -File |
    Where-Object { $_.Extension -in @('.exe', '.zip', '.yml', '.yaml') -and
                   $_.Name -notmatch 'RELEASES' }

if ($Artifacts.Count -eq 0) {
    Write-VxError "Nenhum artefato encontrado em: $ElectronDist"
    exit 1
}

Write-VxOk "$($Artifacts.Count) artefato(s) encontrado(s)"
foreach ($a in $Artifacts) {
    Write-VxInfo $a.FullName
}

# ── Detectar versao ──────────────────────────────────────────────
if (-not $Version) {
    # Tenta ler do .env do Laravel
    $EnvFile = Join-Path $LaravelDir ".env"
    if (Test-Path -LiteralPath $EnvFile) {
        $VersionLine = Get-Content $EnvFile | Where-Object { $_ -match "^NATIVEPHP_APP_VERSION\s*=" }
        if ($VersionLine) {
            $Version = ($VersionLine -split "=", 2)[1].Trim().Trim('"').Trim("'")
        }
    }
    # Fallback: tenta ler do nome do .exe
    if (-not $Version) {
        $ExeFile = $Artifacts | Where-Object { $_.Extension -eq '.exe' } | Select-Object -First 1
        if ($ExeFile -and $ExeFile.Name -match '[\d]+\.[\d]+\.[\d]+') {
            $Version = $Matches[0]
        }
    }
    # Fallback final
    if (-not $Version) {
        $Version = (Get-Date -Format "yyyy.MM.dd")
    }
}

Write-VxOk "Versao detectada: $Version"

# ── Copiar para dist/windows/<versao>/ ───────────────────────────
Write-VxSection "COPIANDO ARTEFATOS"

$DestDir = Join-Path $OutputRoot $Version
New-Item -ItemType Directory -Path $DestDir -Force | Out-Null
Write-VxStep "Destino: $DestDir"

$Copied = 0
foreach ($Art in $Artifacts) {
    $Dest = Join-Path $DestDir $Art.Name
    Copy-Item -LiteralPath $Art.FullName -Destination $Dest -Force
    Write-VxOk "Copiado: $($Art.Name)"
    $Copied++
}

# ── Criar/atualizar pasta "latest" ──────────────────────────────
$LatestDir = Join-Path $OutputRoot "latest"
if (Test-Path -LiteralPath $LatestDir) {
    Remove-Item -LiteralPath $LatestDir -Recurse -Force
}
New-Item -ItemType Directory -Path $LatestDir -Force | Out-Null
foreach ($Art in $Artifacts) {
    Copy-Item -LiteralPath $Art.FullName -Destination (Join-Path $LatestDir $Art.Name) -Force
}
Write-VxOk "Pasta 'latest' atualizada"

# ── Gravar metadados ─────────────────────────────────────────────
$Meta = [PSCustomObject]@{
    version   = $Version
    built_at  = (Get-Date -Format "yyyy-MM-dd HH:mm:ss")
    artifacts = ($Artifacts | ForEach-Object { $_.Name })
    source    = $ElectronDist
    dest      = $DestDir
}
$MetaFile = Join-Path $DestDir "build-info.json"
$Meta | ConvertTo-Json -Depth 3 | Set-Content -Encoding UTF8 -Path $MetaFile
Write-VxOk "Metadados gravados em build-info.json"

# ── Resumo ────────────────────────────────────────────────────────
Write-VxSection "RESUMO"
Write-VxInfo "Versao   : $Version"
Write-VxInfo "Arquivos : $Copied copiado(s)"
Write-VxInfo "Destino  : $DestDir"
Write-VxInfo ""
Write-VxInfo "Estrutura:"
Write-VxInfo "  dist\"
Write-VxInfo "  └── windows\"
Write-VxInfo "      ├── $Version\     <- esta versao"
Write-VxInfo "      └── latest\       <- sempre o mais recente"

Write-VxDone "Artefatos publicados com sucesso."
