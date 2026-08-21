[CmdletBinding()]
param(
    [switch]$PublishElectron
)

$ErrorActionPreference = "Stop"
$RootDir        = Resolve-Path (Join-Path $PSScriptRoot "..\..")
$LaravelDir     = Join-Path $RootDir "frontend"
$PhpExe         = Join-Path $RootDir ".build\tools\php\php.exe"
$ComposerPhar   = Join-Path $RootDir ".build\tools\composer\composer.phar"
$ComposerBat    = Join-Path $RootDir ".build\tools\composer\composer.bat"
$NodeDir        = Join-Path $RootDir ".build\tools\node"
$NpmCmd         = Join-Path $NodeDir "npm.cmd"
$ComposerHome   = Join-Path $RootDir ".build\composer-home"
$ComposerCache  = Join-Path $RootDir ".build\composer-cache"
$NpmCache       = Join-Path $RootDir ".build\npm-cache"
$PhpDir         = Split-Path -Parent $PhpExe
$PhpIni         = Join-Path $PhpDir "php.ini"

. (Join-Path $PSScriptRoot "VulnixConsole.ps1")

function Invoke-Checked {
    param([string]$FilePath, [string[]]$Arguments, [string]$ErrorMessage)
    & $FilePath @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$ErrorMessage Codigo: $LASTEXITCODE" }
}

Write-VxBanner "Preparar NativePHP"

# ─────────────────────────────────────────────────
Write-VxSection "FERRAMENTAS"

if (-not (Test-Path -LiteralPath $PhpExe) -or -not (Test-Path -LiteralPath $ComposerPhar) -or -not (Test-Path -LiteralPath $NpmCmd)) {
    Write-VxStep "Ferramentas portateis nao encontradas. Baixando..."
    Invoke-Checked -FilePath (Join-Path $RootDir "scripts\windows\bootstrap-build.bat") -Arguments @() -ErrorMessage "Falha ao baixar ferramentas portateis."
}

if (-not (Test-Path -LiteralPath $PhpExe)) {
    throw "PHP portatil nao encontrado. Rode .\vulnix.bat -> opcao [1]."
}
if (-not (Test-Path -LiteralPath $ComposerPhar)) {
    throw "Composer portatil nao encontrado. Rode .\vulnix.bat -> opcao [1]."
}
if (-not (Test-Path -LiteralPath $NpmCmd)) {
    throw "npm portatil nao encontrado. Rode .\vulnix.bat -> opcao [1]."
}
Write-VxOk "PHP, Composer e npm OK"

$env:PHPRC              = $PhpDir
$env:PATH               = "$PhpDir;$(Split-Path -Parent $ComposerBat);$NodeDir;$env:PATH"
$env:COMPOSER_HOME      = $ComposerHome
$env:COMPOSER_CACHE_DIR = $ComposerCache
$env:NPM_CONFIG_CACHE   = $NpmCache
$env:NPM_CONFIG_UPDATE_NOTIFIER = "false"
New-Item -ItemType Directory -Path $ComposerHome  -Force | Out-Null
New-Item -ItemType Directory -Path $ComposerCache -Force | Out-Null
New-Item -ItemType Directory -Path $NpmCache      -Force | Out-Null

$laravelRuntimeDirs = @(
    "bootstrap\cache",
    "storage\framework\cache",
    "storage\framework\cache\data",
    "storage\framework\sessions",
    "storage\framework\views",
    "storage\logs"
)

foreach ($relativePath in $laravelRuntimeDirs) {
    New-Item -ItemType Directory -Path (Join-Path $LaravelDir $relativePath) -Force | Out-Null
}

$bootstrapCache = Join-Path $LaravelDir "bootstrap\cache"
$currentUser = "$env:USERDOMAIN\$env:USERNAME"
& icacls $bootstrapCache /grant "${currentUser}:(OI)(CI)F" /T *> $null
Remove-Item -LiteralPath (Join-Path $bootstrapCache "packages.php") -Force -ErrorAction SilentlyContinue
Remove-Item -LiteralPath (Join-Path $bootstrapCache "services.php") -Force -ErrorAction SilentlyContinue
Remove-Item -Path (Join-Path $bootstrapCache "*.tmp") -Force -ErrorAction SilentlyContinue

# ─────────────────────────────────────────────────
Write-VxSection "DEPENDENCIAS PHP / NATIVEPHP"

Push-Location $LaravelDir
try {
    if (-not (Test-Path -LiteralPath (Join-Path $LaravelDir "vendor\autoload.php"))) {
        Write-VxStep "Instalando dependencias PHP do Laravel via Composer..."
        Invoke-Checked `
            -FilePath $PhpExe `
            -Arguments @("-c", $PhpIni, $ComposerPhar, "install", "--no-dev", "--optimize-autoloader", "--prefer-dist", "--no-interaction") `
            -ErrorMessage "Falha ao instalar dependencias PHP do Laravel."
        Write-VxOk "vendor/ instalado"
    } else {
        Write-VxOk "vendor/ ja existe"
    }

    Write-VxStep "Instalando NativePHP Desktop..."
    Invoke-Checked `
        -FilePath $PhpExe `
        -Arguments @("-c", $PhpIni, $ComposerPhar, "require", "nativephp/desktop:^2.2", "--with-all-dependencies", "--no-interaction") `
        -ErrorMessage "Falha ao instalar NativePHP Desktop."
    Write-VxOk "NativePHP Desktop instalado"

    if ($PublishElectron) {
        Write-VxStep "Rodando native:install --publish..."
        Invoke-Checked -FilePath $PhpExe -Arguments @("-c", $PhpIni, "artisan", "native:install", "--publish", "--force", "--no-interaction") -ErrorMessage "Falha ao rodar native:install --publish."
    } else {
        Write-VxStep "Rodando native:install..."
        Invoke-Checked -FilePath $PhpExe -Arguments @("-c", $PhpIni, "artisan", "native:install", "--force", "--no-interaction") -ErrorMessage "Falha ao rodar native:install."
    }
    Write-VxOk "native:install concluido"

    Write-VxStep "Instalando dependencias Node do NativePHP Electron..."
    & $NpmCmd install
    if ($LASTEXITCODE -ne 0) { throw "Falha ao instalar dependencias Node do NativePHP. Codigo: $LASTEXITCODE" }
    Write-VxOk "node_modules do Electron instalados"
} finally {
    Pop-Location
}

# ─────────────────────────────────────────────────
Write-VxSection "FINALIZANDO"

Write-VxStep "Aplicando patch no electron-builder..."
Invoke-Checked -FilePath "powershell" -Arguments @(
    "-NoProfile", "-ExecutionPolicy", "Bypass", "-File",
    (Join-Path $PSScriptRoot "Patch-NativeElectronBuilder.ps1"),
    "-ProjectRoot", $RootDir
) -ErrorMessage "Falha ao aplicar patch no build Electron do NativePHP."
Write-VxOk "Patch aplicado"

Write-VxStep "Preparando .env do Laravel..."
Invoke-Checked -FilePath (Join-Path $RootDir "scripts\windows\ensure-laravel-env.bat") -Arguments @() -ErrorMessage "Falha ao preparar .env do Laravel."
Write-VxOk ".env do Laravel OK"

Write-VxDone "NativePHP preparado. Rode .\vulnix.bat -> [3] para abrir em modo dev."
