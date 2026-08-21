[CmdletBinding()]
param(
    [string]$LaravelDir = "",
    [string]$PhpExe = ""
)

$ErrorActionPreference = "Stop"
$RootDir = Resolve-Path (Join-Path $PSScriptRoot "..\..")

if (-not $LaravelDir) {
    $LaravelDir = Join-Path $RootDir "frontend"
}
if (-not $PhpExe) {
    $PhpExe = Join-Path $RootDir ".build\tools\php\php.exe"
}

$EnvPath = Join-Path $LaravelDir ".env"
$EnvExamplePath = Join-Path $LaravelDir ".env.example"
$BackendDbPath = Join-Path $RootDir "backend\var\vulnix.db"

function Set-DotEnvValue {
    param(
        [string]$Path,
        [string]$Key,
        [string]$Value
    )

    $escapedValue = $Value.Replace("\", "/").Replace('"', '\"')
    if ($escapedValue -match "^(true|false|null|[0-9]+)$") {
        $line = "$Key=$escapedValue"
    } else {
        $line = "$Key=""$escapedValue"""
    }

    if (Test-Path -LiteralPath $Path) {
        $lines = Get-Content -LiteralPath $Path
    } else {
        $lines = @()
    }

    $updated = $false
    $newLines = foreach ($existingLine in $lines) {
        if ($existingLine -match "^\s*$([regex]::Escape($Key))=") {
            $updated = $true
            $line
        } else {
            $existingLine
        }
    }

    if (-not $updated) {
        $newLines += $line
    }

    Set-Content -LiteralPath $Path -Value $newLines -Encoding UTF8
}

function Test-DotEnvHasValue {
    param(
        [string]$Path,
        [string]$Key
    )

    if (-not (Test-Path -LiteralPath $Path)) {
        return $false
    }

    $line = Get-Content -LiteralPath $Path | Where-Object { $_ -match "^\s*$([regex]::Escape($Key))=(.+)$" } | Select-Object -First 1
    if (-not $line) {
        return $false
    }

    $value = ($line -split "=", 2)[1].Trim().Trim('"').Trim("'")
    return -not [string]::IsNullOrWhiteSpace($value)
}

if (-not (Test-Path -LiteralPath $LaravelDir)) {
    throw "LaravelDir nao encontrado: $LaravelDir"
}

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

$currentUser = "$env:USERDOMAIN\$env:USERNAME"
$bootstrapCache = Join-Path $LaravelDir "bootstrap\cache"
& icacls $bootstrapCache /grant "${currentUser}:(OI)(CI)F" /T *> $null
Remove-Item -Path (Join-Path $bootstrapCache "*.tmp") -Force -ErrorAction SilentlyContinue

if (-not (Test-Path -LiteralPath $EnvPath)) {
    if (-not (Test-Path -LiteralPath $EnvExamplePath)) {
        throw ".env.example nao encontrado em $LaravelDir"
    }
    Copy-Item -LiteralPath $EnvExamplePath -Destination $EnvPath
}

if (-not (Test-Path -LiteralPath $BackendDbPath)) {
    New-Item -ItemType File -Path $BackendDbPath -Force | Out-Null
}

& icacls (Split-Path -Parent $BackendDbPath) /grant "${currentUser}:(OI)(CI)F" /T *> $null

Set-DotEnvValue -Path $EnvPath -Key "APP_NAME" -Value "Vulnix"
Set-DotEnvValue -Path $EnvPath -Key "APP_ENV" -Value "local"
Set-DotEnvValue -Path $EnvPath -Key "APP_DEBUG" -Value "true"
Set-DotEnvValue -Path $EnvPath -Key "APP_URL" -Value "http://127.0.0.1:8000"
Set-DotEnvValue -Path $EnvPath -Key "DB_CONNECTION" -Value "sqlite"
Set-DotEnvValue -Path $EnvPath -Key "DB_DATABASE" -Value $BackendDbPath
Set-DotEnvValue -Path $EnvPath -Key "VULNIX_API_URL" -Value "http://127.0.0.1:8001"
Set-DotEnvValue -Path $EnvPath -Key "SESSION_DRIVER" -Value "file"
Set-DotEnvValue -Path $EnvPath -Key "QUEUE_CONNECTION" -Value "sync"
Set-DotEnvValue -Path $EnvPath -Key "CACHE_STORE" -Value "file"
Set-DotEnvValue -Path $EnvPath -Key "NATIVEPHP_APP_ID" -Value "com.vulnix.app"
Set-DotEnvValue -Path $EnvPath -Key "NATIVEPHP_APP_VERSION" -Value "1.0.0"
Set-DotEnvValue -Path $EnvPath -Key "NATIVEPHP_UPDATER_ENABLED" -Value "false"

if ((Test-Path -LiteralPath $PhpExe) -and (Test-Path -LiteralPath (Join-Path $LaravelDir "vendor\autoload.php"))) {
    if (-not (Test-DotEnvHasValue -Path $EnvPath -Key "APP_KEY")) {
        Push-Location $LaravelDir
        try {
            $phpDir = Split-Path -Parent $PhpExe
            $phpIni = Join-Path $phpDir "php.ini"
            $env:PHPRC = $phpDir
            $env:PATH = "$phpDir;$env:PATH"
            & $PhpExe -c $phpIni artisan key:generate --force --no-interaction
            if ($LASTEXITCODE -ne 0) {
                throw "php artisan key:generate falhou com codigo $LASTEXITCODE"
            }
        } finally {
            Pop-Location
        }
    }

    $artisanPath = Join-Path $LaravelDir "artisan"
    if (Test-Path -LiteralPath $artisanPath) {
        Push-Location $LaravelDir
        try {
            $phpDir = Split-Path -Parent $PhpExe
            $phpIni = Join-Path $phpDir "php.ini"
            $migrationOutput = & $PhpExe -c $phpIni artisan migrate --force --no-interaction 2>&1
            if ($LASTEXITCODE -ne 0) {
                $detail = ($migrationOutput | Out-String).Trim()
                throw "Falha ao preparar o banco operacional do aplicativo. $detail"
            }
        } finally {
            Pop-Location
        }
    }
}

Write-Host "Laravel .env pronto em $EnvPath"
