param(
    [string]$ProjectRoot = ""
)

$ErrorActionPreference = "Stop"

if (-not $ProjectRoot) {
    $ProjectRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot "..\.."))
}

. (Join-Path $PSScriptRoot "FilesystemHelpers.ps1")
. (Join-Path $PSScriptRoot "VulnixConsole.ps1")

$ToolsDir = Join-Path $ProjectRoot ".build\tools"
$PythonDir = Join-Path $ToolsDir "python"
$PythonExe = Join-Path $PythonDir "python.exe"
$DownloadsDir = Join-Path $ToolsDir "downloads"
$GetPipScript = Join-Path $DownloadsDir "get-pip.py"
$GetPipUrl = "https://bootstrap.pypa.io/get-pip.py"
$BootstrapScript = Join-Path $ProjectRoot "scripts\bootstrap-build.bat"

function Test-BundledPythonPip {
    param([string]$Exe = $PythonExe)

    if (-not (Test-Path -LiteralPath $Exe)) {
        return $false
    }

    $prevEAP = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    & $Exe -c "import pip; print('ok')" 1>$null 2>$null
    $ok = ($LASTEXITCODE -eq 0)
    $ErrorActionPreference = $prevEAP
    return $ok
}

function Enable-PythonSitePackages {
    param([string]$DestinationPath = $PythonDir)

    $pthFiles = Get-ChildItem -LiteralPath $DestinationPath -Filter "python*._pth" -File -ErrorAction SilentlyContinue
    foreach ($pthFile in $pthFiles) {
        $lines = Get-Content -LiteralPath $pthFile.FullName
        $newLines = foreach ($line in $lines) {
            if ($line -match '^\s*#\s*import\s+site') {
                'import site'
            } else {
                $line
            }
        }
        if ($newLines -notcontains 'Lib\site-packages') {
            $newLines += 'Lib\site-packages'
        }
        Set-Content -LiteralPath $pthFile.FullName -Value $newLines -Encoding ASCII
    }

    $sitePackages = Join-Path $DestinationPath "Lib\site-packages"
    New-Item -ItemType Directory -Path $sitePackages -Force | Out-Null
}

function Get-OfflinePipWheelArguments {
    $offlineDir = Join-Path $ProjectRoot "scripts\offline\python-wheels"
    $downloadedDir = Join-Path $DownloadsDir "python-wheels"
    foreach ($wheelDir in @($offlineDir, $downloadedDir)) {
        if (-not (Test-Path -LiteralPath $wheelDir)) {
            continue
        }
        $pipWheel = Get-ChildItem -LiteralPath $wheelDir -Filter "pip-*-py3-none-any.whl" -File -ErrorAction SilentlyContinue |
            Sort-Object Name -Descending |
            Select-Object -First 1
        if ($pipWheel) {
            return @("--no-index", "--find-links", $wheelDir)
        }
    }
    return @()
}

function Install-BundledPythonPip {
    param(
        [string]$Exe = $PythonExe,
        [string]$DestinationPath = $PythonDir
    )

    if (-not (Test-Path -LiteralPath $Exe)) {
        throw "python.exe nao encontrado em $Exe"
    }

    Stop-ProcessesUnderDirectory -DirectoryPath $DestinationPath
    Enable-PythonSitePackages -DestinationPath $DestinationPath

    New-Item -ItemType Directory -Path $DownloadsDir -Force | Out-Null

    if (-not (Test-Path -LiteralPath $GetPipScript)) {
        $offlineGetPip = Join-Path $ProjectRoot "scripts\offline\get-pip.py"
        if (Test-Path -LiteralPath $offlineGetPip) {
            Copy-Item -LiteralPath $offlineGetPip -Destination $GetPipScript -Force
        } else {
            Write-VxStep "Baixando get-pip.py..."
            Invoke-WebRequest -Uri $GetPipUrl -OutFile $GetPipScript -UseBasicParsing -TimeoutSec 180
        }
    }

    Write-VxStep "Instalando pip no Python portatil..."
    $getPipArgs = @($GetPipScript, "--no-warn-script-location", "--no-cache-dir") + @(Get-OfflinePipWheelArguments)
    $prevEAP = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    & $Exe @getPipArgs 2>&1 | ForEach-Object { Write-Host "  $_" }
    $pipExit = $LASTEXITCODE
    $ErrorActionPreference = $prevEAP

    if ($pipExit -ne 0) {
        throw "get-pip.py falhou com codigo $pipExit."
    }

    if (-not (Test-BundledPythonPip -Exe $Exe)) {
        throw "pip ainda indisponivel apos get-pip.py."
    }
}

function Ensure-BundledPython {
    param(
        [string]$Root = $ProjectRoot,
        [switch]$AllowBootstrap
    )

    if (Test-BundledPythonPip) {
        return
    }

    Write-VxWarn "Python portatil encontrado, mas pip nao esta funcional."

    try {
        Install-BundledPythonPip
        Write-VxOk "pip reparado no Python portatil"
        return
    } catch {
        Write-VxWarn "Reparo leve do pip falhou: $($_.Exception.Message)"
    }

    if (-not $AllowBootstrap) {
        throw "Nao foi possivel reparar pip. Rode .\vulnix.bat -> [1] Preparar ferramentas."
    }

    Write-VxStep "Reinstalando Python portatil via bootstrap..."
    Stop-ProcessesUnderDirectory -DirectoryPath (Join-Path $Root ".build\tools\python")
    & $BootstrapScript
    if ($LASTEXITCODE -ne 0) {
        throw "Bootstrap falhou com codigo $LASTEXITCODE."
    }

    if (-not (Test-BundledPythonPip)) {
        throw "Python portatil reinstalado, mas pip continua indisponivel."
    }

    Write-VxOk "Python portatil reinstalado com pip"
}

if ($MyInvocation.InvocationName -ne '.') {
    Ensure-BundledPython -AllowBootstrap
}
