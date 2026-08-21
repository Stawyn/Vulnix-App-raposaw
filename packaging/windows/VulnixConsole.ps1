# Shared console UI helpers for Vulnix build/dev scripts.
# Dot-source this file at the top of each PS1:
#   . (Join-Path $PSScriptRoot "VulnixConsole.ps1")

$VX_VERSION = "1.0.0"

function Write-VxBanner {
    param([string]$Subtitle = "")
    Write-Host ""
    Write-Host "  ============================================" -ForegroundColor DarkCyan
    Write-Host "          V U L N I X   v$VX_VERSION          " -ForegroundColor Cyan
    if ($Subtitle) {
        $pad = [math]::Max(0, [math]::Floor((44 - $Subtitle.Length) / 2))
        Write-Host ("  " + (" " * $pad) + $Subtitle) -ForegroundColor DarkGray
    }
    Write-Host "  ============================================" -ForegroundColor DarkCyan
    Write-Host ""
}

function Write-VxSection {
    param([string]$Title)
    Write-Host ""
    Write-Host "  $Title" -ForegroundColor Cyan
    Write-Host "  --------------------------------------------" -ForegroundColor DarkCyan
}

function Write-VxOk {
    param([string]$Message, [string]$Detail = "")
    if ($Detail) {
        Write-Host "  [+] $Message" -ForegroundColor Green -NoNewline
        Write-Host "  $Detail" -ForegroundColor DarkGray
    } else {
        Write-Host "  [+] $Message" -ForegroundColor Green
    }
}

function Write-VxWarn {
    param([string]$Message)
    Write-Host "  [!] $Message" -ForegroundColor Yellow
}

function Write-VxError {
    param([string]$Message)
    Write-Host "  [x] $Message" -ForegroundColor Red
}

function Write-VxStep {
    param([string]$Message)
    Write-Host "  >>> $Message" -ForegroundColor Cyan
}

function Write-VxLoadingBar {
    param(
        [string]$Message,
        [int]$Elapsed,
        [int]$Total,
        [string]$Detail = ""
    )
    $width = 28
    $safeTotal = [math]::Max(1, $Total)
    $ratio = [math]::Min(1, $Elapsed / $safeTotal)
    $filled = [math]::Min($width, [math]::Floor($ratio * $width))
    $empty = $width - $filled
    $percent = [math]::Min(99, [math]::Floor($ratio * 100))
    $spin = @("|", "/", "-", "\")[$Elapsed % 4]
    $bar = ("#" * $filled) + ("." * $empty)
    $suffix = if ($Detail) { "  $Detail" } else { "" }
    $line = "  $spin  $Message [$bar] $percent%  ${Elapsed}s/${Total}s$suffix"
    Write-Host ("`r" + $line.PadRight(118)) -NoNewline -ForegroundColor Cyan
}

function Clear-VxLoadingLine {
    Write-Host ("`r" + (" " * 118) + "`r") -NoNewline
}

function Write-VxInfo {
    param([string]$Message)
    Write-Host "      $Message" -ForegroundColor DarkGray
}

function Write-VxDivider {
    Write-Host "  --------------------------------------------" -ForegroundColor DarkGray
}

function Write-VxDone {
    param([string]$Message = "Operacao concluida.")
    Write-Host ""
    Write-VxDivider
    Write-Host "  $Message" -ForegroundColor Green
    Write-Host ""
}
