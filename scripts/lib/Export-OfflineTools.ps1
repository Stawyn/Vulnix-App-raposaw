[CmdletBinding()]
param()

$ErrorActionPreference = "Stop"
$RootDir        = Resolve-Path (Join-Path $PSScriptRoot "..\..")
$DownloadsDir   = Join-Path $RootDir ".build\tools\downloads"
$ComposerDir    = Join-Path $RootDir ".build\tools\composer"
$OfflineDir     = Join-Path $RootDir "scripts\offline"

. (Join-Path $PSScriptRoot "VulnixConsole.ps1")

New-Item -ItemType Directory -Path $OfflineDir -Force | Out-Null

Write-VxBanner "Criar Cache Offline"
Write-VxInfo "Destino: $OfflineDir"

# ─────────────────────────────────────────────────
Write-VxSection "COPIANDO ARQUIVOS DE DOWNLOAD"

$items = @(
    @{ Source = Join-Path $DownloadsDir "php-portable.zip";   Destination = "php-portable.zip" },
    @{ Source = Join-Path $DownloadsDir "node-portable.zip";  Destination = "node-v24.15.0-win-x64.zip" },
    @{ Source = Join-Path $DownloadsDir "python-embed.zip";   Destination = "python-3.12.10-embed-amd64.zip" },
    @{ Source = Join-Path $DownloadsDir "python-installer.exe"; Destination = "python-3.12.10-amd64.exe" },
    @{ Source = Join-Path $DownloadsDir "get-pip.py";         Destination = "get-pip.py" },
    @{ Source = Join-Path $DownloadsDir "glow_2.1.2_Windows_x86_64.zip"; Destination = "glow_2.1.2_Windows_x86_64.zip" },
    @{ Source = Join-Path $ComposerDir  "composer.phar";      Destination = "composer.phar" },
    @{ Source = Join-Path $ComposerDir  "composer.phar.sha256"; Destination = "composer.phar.sha256" }
)

foreach ($item in $items) {
    if (Test-Path -LiteralPath $item.Source) {
        $target = Join-Path $OfflineDir $item.Destination
        Copy-Item -LiteralPath $item.Source -Destination $target -Force
        Write-VxOk $item.Destination
    } else {
        Write-VxWarn "Nao encontrado (execute opcao [1] primeiro): $($item.Source)"
    }
}

# ─────────────────────────────────────────────────
Write-VxSection "PYTHON WHEELS (pip offline)"

$downloadedWheelsDir = Join-Path $DownloadsDir "python-wheels"
$offlineWheelsDir    = Join-Path $OfflineDir "python-wheels"
New-Item -ItemType Directory -Path $offlineWheelsDir -Force | Out-Null

if (Test-Path -LiteralPath $downloadedWheelsDir) {
    Get-ChildItem -LiteralPath $downloadedWheelsDir -Filter "*.whl" -File |
        ForEach-Object {
            Copy-Item -LiteralPath $_.FullName -Destination (Join-Path $offlineWheelsDir $_.Name) -Force
            Write-VxOk "python-wheels\$($_.Name)"
        }
}

$existingPipWheel = Get-ChildItem -LiteralPath $offlineWheelsDir -Filter "pip-*-py3-none-any.whl" -File -ErrorAction SilentlyContinue |
    Sort-Object Name -Descending | Select-Object -First 1

if ($existingPipWheel) {
    Write-VxOk "pip wheel" "$($existingPipWheel.Name)"
} else {
    try {
        Write-VxStep "Baixando wheel do pip para cache offline..."
        $pipMeta  = Invoke-RestMethod -Uri "https://pypi.org/pypi/pip/json" -TimeoutSec 180
        $pipWheel = $pipMeta.urls | Where-Object { $_.filename -like "pip-*-py3-none-any.whl" } | Select-Object -First 1
        if ($pipWheel) {
            $targetWheel = Join-Path $offlineWheelsDir $pipWheel.filename
            Invoke-WebRequest -Uri $pipWheel.url -OutFile $targetWheel -UseBasicParsing -TimeoutSec 180
            Write-VxOk "python-wheels\$($pipWheel.filename)"
        } else {
            Write-VxWarn "Wheel do pip nao encontrado no PyPI."
        }
    } catch {
        Write-VxWarn "Nao foi possivel baixar wheel do pip: $($_.Exception.Message)"
    }
}

# ─────────────────────────────────────────────────
Write-VxSection "VC++ RUNTIME DLLS"

$vcDlls    = @("vcruntime140.dll", "vcruntime140_1.dll", "msvcp140.dll")
$vcExports = @(
    @{ SourceDir = "$env:SystemRoot\System32"; Destination = "vcredist\x64"; Label = "x64" },
    @{ SourceDir = "$env:SystemRoot\SysWOW64"; Destination = "vcredist\x86"; Label = "x86" }
)

New-Item -ItemType Directory -Path (Join-Path $OfflineDir "vcredist") -Force | Out-Null
foreach ($export in $vcExports) {
    $targetDir = Join-Path $OfflineDir $export.Destination
    New-Item -ItemType Directory -Path $targetDir -Force | Out-Null
    foreach ($dll in $vcDlls) {
        $src = Join-Path $export.SourceDir $dll
        if (Test-Path -LiteralPath $src) {
            Copy-Item -LiteralPath $src -Destination (Join-Path $targetDir $dll) -Force
            Write-VxOk "$($export.Destination)\$dll"
            if ($export.Label -eq "x64") {
                Copy-Item -LiteralPath $src -Destination (Join-Path (Join-Path $OfflineDir "vcredist") $dll) -Force
            }
        } elseif (Test-Path -LiteralPath (Join-Path $targetDir $dll)) {
            Write-VxOk "$($export.Destination)\$dll  (ja em cache)"
        } else {
            Write-VxWarn "$dll nao encontrado em $($export.SourceDir)  (VC++ $($export.Label) pode nao estar instalado)"
        }
    }
}

Write-VxDone "Cache offline salvo em: $OfflineDir"
Write-VxInfo "Copie a pasta 'scripts\offline' junto com o projeto para builds sem internet."
