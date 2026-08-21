<#
.SYNOPSIS
  Verifica e instala motores de varredura em backend/Tools_bin antes do modo dev.

.PARAMETER ProjectRoot
  Raiz do repositorio Vulnix.

.PARAMETER InstallMissing
  Baixa/instala automaticamente motores que suportam instalacao silenciosa (nuclei, subfinder).

.PARAMETER InstallPlaywright
  Garante Chromium do Playwright para snapshots do backend.
#>
param(
    [string]$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path,
    [switch]$InstallMissing,
    [switch]$InstallPlaywright
)

$ErrorActionPreference = "Stop"
$ProjectRoot = [System.IO.Path]::GetFullPath($ProjectRoot.Trim('"'))

. (Join-Path $PSScriptRoot "VulnixConsole.ps1")

$backendPython = Join-Path $ProjectRoot ".build\tools\python\python.exe"
$toolsRoot     = Join-Path $ProjectRoot "backend\Tools_bin"

function Test-MotorPath {
    param([string]$RelativePath)
    Test-Path -LiteralPath (Join-Path $ProjectRoot $RelativePath)
}

function Invoke-MotorInstaller {
    param(
        [string]$Label,
        [string]$ScriptName
    )

    $installer = Join-Path $PSScriptRoot $ScriptName
    if (-not (Test-Path -LiteralPath $installer)) {
        Write-VxWarn "Instalador ausente para $Label`: $installer"
        return $false
    }

    Write-VxStep "Instalando $Label..."
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $installer
    if ($LASTEXITCODE -ne 0) {
        Write-VxWarn "Falha ao instalar $Label (codigo $LASTEXITCODE)."
        return $false
    }

    return $true
}

Write-VxSection "MOTORES DE VARREDURA"

$motors = @(
    @{
        Label    = "Port Scan (nmap)"
        Path     = "backend\Tools_bin\nmap\nmap.exe"
        Installer = $null
        MenuHint = "copie nmap para backend\Tools_bin\nmap ou use o pacote completo"
    }
    @{
        Label    = "Discovery"
        Path     = "backend\Tools_bin\subfinder\subfinder.exe"
        Installer = "Install-Subfinder.ps1"
        MenuHint = "[S] no menu"
    }
    @{
        Label    = "CVE Scan"
        Path     = "backend\Tools_bin\nuclei\nuclei.exe"
        Installer = "Install-Nuclei.ps1"
        MenuHint = "[E] no menu"
    }
    @{
        Label    = "Auditoria web"
        Path     = "backend\Tools_bin\burp\BurpSuiteAPI.exe"
        Installer = $null
        MenuHint = "copie o componente de auditoria web para o pacote portátil"
    }
)

$missing = 0
foreach ($motor in $motors) {
    if (Test-MotorPath $motor.Path) {
        Write-VxOk $motor.Label
        continue
    }

    $missing++
    if ($InstallMissing -and $motor.Installer) {
        if (Invoke-MotorInstaller -Label $motor.Label -ScriptName $motor.Installer) {
            if (Test-MotorPath $motor.Path) {
                Write-VxOk "$($motor.Label) instalado"
                $missing--
                continue
            }
        }
    }

    Write-VxWarn "$($motor.Label) ausente. $($motor.MenuHint)"
}

if ($InstallPlaywright -and (Test-Path -LiteralPath $backendPython)) {
    $playwrightBrowsers = Join-Path $ProjectRoot ".build\playwright-browsers"
    $env:PLAYWRIGHT_BROWSERS_PATH = $playwrightBrowsers
    if (-not (Test-Path -LiteralPath $playwrightBrowsers)) {
        New-Item -ItemType Directory -Path $playwrightBrowsers -Force | Out-Null
    }

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    & $backendPython -c "import playwright" 2>$null | Out-Null
    $hasPlaywright = ($LASTEXITCODE -eq 0)
    $ErrorActionPreference = $prevEap

    if ($hasPlaywright) {
        Write-VxStep "Verificando Chromium do Playwright (snapshots)..."
        & $backendPython -m playwright install chromium 2>&1 | Out-Null
        if ($LASTEXITCODE -eq 0) {
            Write-VxOk "Playwright Chromium pronto"
        } else {
            Write-VxWarn "Nao foi possivel instalar Chromium do Playwright."
        }
    }
}

if ($missing -gt 0) {
    Write-VxInfo "Alguns motores seguem ausentes; varreduras desse tipo podem falhar ate instalar."
}

exit [int]$missing
