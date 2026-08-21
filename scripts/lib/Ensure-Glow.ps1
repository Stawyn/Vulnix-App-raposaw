[CmdletBinding()]
param(
    [switch]$Force,
    [switch]$Optional,
    [switch]$OfflineOnly
)

$ErrorActionPreference = 'Stop'
$RootDir = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
. (Join-Path $PSScriptRoot 'ArchiveHelpers.ps1')
. (Join-Path $PSScriptRoot 'VulnixConsole.ps1')

$GlowVersion = '2.1.2'
$GlowAsset = "glow_${GlowVersion}_Windows_x86_64.zip"
$GlowUrl = "https://github.com/charmbracelet/glow/releases/download/v${GlowVersion}/${GlowAsset}"
$GlowSha256 = '9bc12fce6061b0dd45325401b0d11ec2e45981b76eef2b7fa3c0f941ba5c0b39'

$ToolsDir = Join-Path $RootDir '.build\tools'
$DownloadsDir = Join-Path $ToolsDir 'downloads'
$GlowDir = Join-Path $ToolsDir 'glow'
$GlowExe = Join-Path $GlowDir 'glow.exe'
$ZipPath = Join-Path $DownloadsDir $GlowAsset
$OfflinePath = Join-Path $RootDir "scripts\offline\$GlowAsset"

function Get-HashOrEmpty {
    param([string]$Path)
    if (-not (Test-Path -LiteralPath $Path)) { return '' }
    try { return (Get-FileHash -LiteralPath $Path -Algorithm SHA256).Hash.ToLowerInvariant() } catch { return '' }
}

function Test-GlowArchive {
    param([string]$Path)
    return ((Get-HashOrEmpty $Path) -eq $GlowSha256)
}

if ((Test-Path -LiteralPath $GlowExe) -and -not $Force) {
    Write-VxOk 'Glow ja esta disponivel' $GlowExe
    return
}

try {
    New-Item -ItemType Directory -Path $DownloadsDir -Force | Out-Null

    if ($Force -and (Test-Path -LiteralPath $GlowDir)) {
        Remove-Item -LiteralPath $GlowDir -Recurse -Force
    }

    if (-not (Test-GlowArchive $ZipPath) -and (Test-Path -LiteralPath $OfflinePath)) {
        Copy-Item -LiteralPath $OfflinePath -Destination $ZipPath -Force
    }

    if (-not (Test-GlowArchive $ZipPath)) {
        if ($OfflineOnly) {
            throw "Arquivo offline do Glow nao encontrado ou com hash invalido: $OfflinePath"
        }

        Write-VxStep "Baixando Glow $GlowVersion..."
        $previousProgressPreference = $ProgressPreference
        $ProgressPreference = 'SilentlyContinue'
        try {
            Invoke-WebRequest -Uri $GlowUrl -OutFile $ZipPath -UseBasicParsing -TimeoutSec 180
        } finally {
            $ProgressPreference = $previousProgressPreference
        }
    }

    if (-not (Test-GlowArchive $ZipPath)) {
        Remove-Item -LiteralPath $ZipPath -Force -ErrorAction SilentlyContinue
        throw "SHA-256 do Glow nao confere. Esperado: $GlowSha256"
    }

    $extractDir = Join-Path $DownloadsDir ("glow-extract-" + [guid]::NewGuid().ToString('N'))
    try {
        Expand-ZipFile -ZipPath $ZipPath -DestinationPath $extractDir
        $candidate = Get-ChildItem -LiteralPath $extractDir -Filter 'glow.exe' -File -Recurse | Select-Object -First 1
        if (-not $candidate) {
            throw 'O ZIP do Glow nao contem glow.exe.'
        }

        New-Item -ItemType Directory -Path $GlowDir -Force | Out-Null
        Copy-Item -LiteralPath $candidate.FullName -Destination $GlowExe -Force
    } finally {
        if (Test-Path -LiteralPath $extractDir) {
            Remove-Item -LiteralPath $extractDir -Recurse -Force -ErrorAction SilentlyContinue
        }
    }

    if (-not (Test-Path -LiteralPath $GlowExe)) {
        throw 'Glow foi extraido, mas glow.exe nao apareceu no runtime.'
    }

    Write-VxOk 'Glow preparado' "$GlowVersion · .build\tools\glow\glow.exe"
} catch {
    if ($Optional) {
        Write-VxWarn "Glow opcional nao foi preparado: $($_.Exception.Message)"
        return
    }
    throw
}
