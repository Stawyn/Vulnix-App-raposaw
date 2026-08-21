[CmdletBinding()]
param(
    [string]$Python = "python",
    [string]$PhpRuntimeDir = ""
)

$ErrorActionPreference = "Continue"
$Issues = New-Object System.Collections.Generic.List[string]
$RequiredPhpExtensions = @("curl", "fileinfo", "mbstring", "openssl", "pdo", "pdo_sqlite", "sqlite3", "tokenizer", "xml", "zip")
$RootDir           = Resolve-Path (Join-Path $PSScriptRoot "..\..")
$BundledToolsDir   = Join-Path $RootDir ".build\tools"
$BundledPhpExe     = Join-Path $BundledToolsDir "php\php.exe"
$BundledPythonExe  = Join-Path $BundledToolsDir "python\python.exe"
$BundledNodeExe    = Join-Path $BundledToolsDir "node\node.exe"
$BundledNpmCmd     = Join-Path $BundledToolsDir "node\npm.cmd"
$BundledComposerPhar = Join-Path $BundledToolsDir "composer\composer.phar"

. (Join-Path $PSScriptRoot "VulnixConsole.ps1")

function Update-PortablePhpIni {
    param([string]$PhpExe)
    if (-not (Test-Path -LiteralPath $PhpExe)) { return }
    $phpDir = Split-Path -Parent ([System.IO.Path]::GetFullPath($PhpExe))
    $phpIni = Join-Path $phpDir "php.ini"
    $content = @(
        "; Vulnix portable PHP configuration",
        "; Keep extension_dir relative to the PHP runtime for portable packages.",
        "extension_dir = `"ext`"",
        "date.timezone = UTC",
        "memory_limit = 512M",
        "max_execution_time = 0",
        "variables_order = `"GPCS`"",
        "openssl.cafile =",
        "curl.cainfo =",
        "",
        "extension=curl",
        "extension=fileinfo",
        "extension=mbstring",
        "extension=openssl",
        "extension=pdo_sqlite",
        "extension=sqlite3",
        "extension=zip"
    )
    try {
        Set-Content -LiteralPath $phpIni -Value $content -Encoding ASCII -ErrorAction Stop
    } catch {
        $msg = "Nao foi possivel atualizar a configuracao PHP portatil. Verifique as permissoes da pasta do aplicativo."
        $Issues.Add($msg)
        Write-VxError $msg
    }
}

function Test-Command {
    param([string]$Name, [string]$Label, [string[]]$CommandArgs = @("--version"), [bool]$Required = $true)
    $cmd = Get-Command $Name -ErrorAction SilentlyContinue
    if (-not $cmd) {
        $msg = "$Label nao encontrado no PATH."
        if ($Required) { $Issues.Add($msg); Write-VxError $msg } else { Write-VxWarn "(opcional) $msg" }
        return
    }
    try {
        $output = & $Name @CommandArgs 2>&1 | Select-Object -First 1
        Write-VxOk "$Label" "$output"
    } catch {
        $msg = "$Label foi encontrado mas falhou ao executar: $($_.Exception.Message)"
        if ($Required) { $Issues.Add($msg); Write-VxError $msg } else { Write-VxWarn $msg }
    }
}

function Test-PhpExtensions {
    param([string]$PhpExe, [string]$Label)
    try {
        $phpCommand = Get-Command $PhpExe -ErrorAction SilentlyContinue
        $phpDir = if ($phpCommand -and $phpCommand.Source) {
            Split-Path -Parent $phpCommand.Source
        } elseif (Test-Path -LiteralPath $PhpExe) {
            Split-Path -Parent ([System.IO.Path]::GetFullPath($PhpExe))
        } else { "" }

        if ($phpDir) {
            $phpIni = Join-Path $phpDir "php.ini"
            $env:PHPRC = $phpDir
            $env:PATH  = "$phpDir;$env:PATH"
            if (Test-Path -LiteralPath $phpIni) {
                $extensions = & $PhpExe -c $phpIni -m 2>&1
            } else {
                $extensions = & $PhpExe -m 2>&1
            }
        } else {
            $extensions = & $PhpExe -m 2>&1
        }

        if ($LASTEXITCODE -ne 0) {
            $msg = "${Label}: PHP falhou ao executar php -m"
            $Issues.Add($msg); Write-VxError $msg; return
        }

        $lowerExtensions = $extensions | ForEach-Object { $_.ToLowerInvariant() }
        $missing = @()
        foreach ($ext in $RequiredPhpExtensions) {
            if ($lowerExtensions -notcontains $ext.ToLowerInvariant()) { $missing += $ext }
        }

        if ($missing.Count -gt 0) {
            $msg = "${Label} sem extensoes necessarias: $($missing -join ', ')"
            $Issues.Add($msg); Write-VxError $msg
        } else {
            Write-VxOk "${Label} extensoes PHP OK" "($($RequiredPhpExtensions -join ', '))"
        }
    } catch {
        $msg = "Nao consegui ler extensoes de ${Label} - $($_.Exception.Message)"
        $Issues.Add($msg); Write-VxError $msg
    }
}

# ─────────────────────────────────────────────────
Write-VxBanner "Checar Ambiente de Build"

Write-VxSection "FERRAMENTAS PORTATEIS"

if (Test-Path -LiteralPath $BundledPythonExe) {
    try {
        $v = & $BundledPythonExe --version 2>&1 | Select-Object -First 1
        Write-VxOk "Python portatil" "$v"
    } catch {
        $msg = "Python portatil encontrado mas falhou: $($_.Exception.Message)"
        $Issues.Add($msg); Write-VxError $msg
    }
} else {
    Test-Command -Name $Python -Label "Python"
}

if (Test-Path -LiteralPath $BundledNpmCmd) {
    try {
        $vNode = & $BundledNodeExe --version 2>&1 | Select-Object -First 1
        $vNpm  = & $BundledNpmCmd  --version 2>&1 | Select-Object -First 1
        Write-VxOk "Node portatil" "$vNode"
        Write-VxOk "npm portatil"  "$vNpm"
    } catch {
        $msg = "Node/npm portatil encontrado mas falhou: $($_.Exception.Message)"
        $Issues.Add($msg); Write-VxError $msg
    }
} else {
    Test-Command -Name "npm.cmd" -Label "Node/npm" -CommandArgs @("--version")
}

if (Test-Path -LiteralPath $BundledPhpExe) {
    Write-VxOk "PHP de build portatil" "$BundledPhpExe"
    Update-PortablePhpIni -PhpExe $BundledPhpExe
    Test-PhpExtensions -PhpExe $BundledPhpExe -Label "PHP de build portatil"
} else {
    Test-Command -Name "php" -Label "PHP de build"
}

if (Test-Path -LiteralPath $BundledComposerPhar) {
    Write-VxOk "Composer portatil" "$BundledComposerPhar"
} elseif (Get-Command "composer" -ErrorAction SilentlyContinue) {
    Test-Command -Name "composer" -Label "Composer"
} else {
    $msg = "Composer nao encontrado. Rode .\vulnix.bat -> opcao [1]."
    $Issues.Add($msg); Write-VxError $msg
}

if ((-not (Test-Path -LiteralPath $BundledPhpExe)) -and (Get-Command "php" -ErrorAction SilentlyContinue)) {
    Test-PhpExtensions -PhpExe "php" -Label "PHP de build"
}

Write-VxSection "PHP RUNTIME FINAL"

if ($PhpRuntimeDir) {
    $phpRuntimeExe = Join-Path $PhpRuntimeDir "php.exe"
    if (Test-Path -LiteralPath $phpRuntimeExe) {
        Write-VxOk "PHP runtime final" "$phpRuntimeExe"
        Update-PortablePhpIni -PhpExe $phpRuntimeExe
        Test-PhpExtensions -PhpExe $phpRuntimeExe -Label "PHP runtime final"
    } else {
        $msg = "PhpRuntimeDir nao contem php.exe: $PhpRuntimeDir"
        $Issues.Add($msg); Write-VxError $msg
    }
} else {
    if (Test-Path -LiteralPath $BundledPhpExe) {
        Write-VxOk "PHP runtime final reutiliza .build\tools\php"
    } else {
        Write-VxWarn "PhpRuntimeDir nao informado. Rode .\vulnix.bat -> opcao [1]."
    }
}

# ─────────────────────────────────────────────────
Write-VxSection "RESULTADO"

if ($Issues.Count -gt 0) {
    Write-Host ""
    Write-VxError "Nao esta pronto para build. Corrija:"
    foreach ($issue in $Issues) { Write-VxInfo "- $issue" }
    Write-Host ""
    exit 1
}

Write-VxDone "Tudo certo para iniciar o build."
