[CmdletBinding()]
param(
    [string]$ProjectRoot = '',
    [int]$Port = 18081,
    [int]$TimeoutSeconds = 120,
    [switch]$KeepTempData
)

$ErrorActionPreference = "Stop"
$ProjectRoot = if ([string]::IsNullOrWhiteSpace($ProjectRoot)) {
    [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
} else {
    [System.IO.Path]::GetFullPath($ProjectRoot.Trim('"'))
}
$BundleRoot = Join-Path $ProjectRoot "dist\backend\vulnix-api"
$Executable = Join-Path $BundleRoot "vulnix-api.exe"
$TempDataDir = Join-Path ([System.IO.Path]::GetTempPath()) ("vulnix-packaged-backend-" + [guid]::NewGuid().ToString("N"))

$resourceFiles = @(
    @{ Relative = "app\resources\catalog\nmap\curated_profiles.json"; Source = "Backend\app\resources\catalog\nmap\curated_profiles.json" },
    @{ Relative = "app\resources\catalog\nmap\nmap-services"; Source = "Backend\app\resources\catalog\nmap\nmap-services" },
    @{ Relative = "app\resources\catalog\nuclei\curated_narratives.json"; Source = "Backend\app\resources\catalog\nuclei\curated_narratives.json" }
)

function Resolve-BundledPath {
    param([string]$Relative)

    $candidates = @(
        (Join-Path $BundleRoot (Join-Path "_internal" $Relative)),
        (Join-Path $BundleRoot $Relative)
    )
    return $candidates | Where-Object { Test-Path -LiteralPath $_ -PathType Leaf } | Select-Object -First 1
}

function Get-Sha256([string]$Path) {
    return (Get-FileHash -LiteralPath $Path -Algorithm SHA256).Hash.ToLowerInvariant()
}

if (-not (Test-Path -LiteralPath $Executable -PathType Leaf)) {
    throw "Executável compilado não encontrado: $Executable. Gere o backend antes deste teste."
}

Write-Host "[CHECK] Conferindo recursos fonte e empacotados..." -ForegroundColor Cyan
foreach ($resource in $resourceFiles) {
    $sourcePath = Join-Path $ProjectRoot $resource.Source
    if (-not (Test-Path -LiteralPath $sourcePath -PathType Leaf)) {
        throw "Recurso fonte ausente: $($resource.Source)"
    }

    $bundlePath = Resolve-BundledPath $resource.Relative
    if (-not $bundlePath) {
        throw "Recurso não encontrado no bundle: $($resource.Relative)"
    }

    $sourceHash = Get-Sha256 $sourcePath
    $bundleHash = Get-Sha256 $bundlePath
    if ($sourceHash -ne $bundleHash) {
        throw "Hash divergente para $($resource.Relative): fonte=$sourceHash bundle=$bundleHash"
    }
    Write-Host "[OK] $($resource.Relative) [$sourceHash]"
}

# Esses arquivos são úteis no checkout, mas não são entradas runtime. A
# ausência deles confirma que a especificação não voltou a empacotar a pasta
# inteira por conveniência.
$unwantedFiles = @(
    "app\resources\catalog\README.md",
    "app\resources\catalog\nmap\README.md",
    "app\resources\catalog\nuclei\README.md",
    "app\resources\catalog\nuclei\index.json",
    "app\resources\catalog\nuclei\examples\scan-local-demo.json"
)
foreach ($relative in $unwantedFiles) {
    if (Resolve-BundledPath $relative) {
        throw "Arquivo de documentação/demo presente no bundle mínimo: $relative"
    }
}
Write-Host "[OK] documentação/demo não foi incluída no bundle mínimo."

$process = $null
$oldApiPort = [Environment]::GetEnvironmentVariable("API_PORT", "Process")
$oldDataDir = [Environment]::GetEnvironmentVariable("VULNIX_DATA_DIR", "Process")
$stdoutPath = $null
$stderrPath = $null

try {
    New-Item -ItemType Directory -Path $TempDataDir -Force | Out-Null
    $stdoutPath = Join-Path $TempDataDir "process.stdout.log"
    $stderrPath = Join-Path $TempDataDir "process.stderr.log"
    $env:API_PORT = [string]$Port
    $env:VULNIX_DATA_DIR = $TempDataDir

    Write-Host "[RUN] Iniciando o executável compilado na porta $Port..." -ForegroundColor Cyan
    $process = Start-Process `
        -FilePath $Executable `
        -WorkingDirectory $BundleRoot `
        -RedirectStandardOutput $stdoutPath `
        -RedirectStandardError $stderrPath `
        -WindowStyle Hidden `
        -PassThru

    $deadline = (Get-Date).AddSeconds($TimeoutSeconds)
    $health = $null
    while ((Get-Date) -lt $deadline) {
        if ($process.HasExited) {
            throw "Executável encerrou antes de responder. Código: $($process.ExitCode)"
        }
        try {
            $health = Invoke-RestMethod -Uri ("http://127.0.0.1:{0}/health" -f $Port) -TimeoutSec 5
            break
        } catch {
            Start-Sleep -Seconds 1
        }
    }

    if (-not $health) {
        throw "Executável não respondeu /health em $TimeoutSeconds segundos."
    }
    if ($health.status -ne "ok") {
        throw "/health retornou status inesperado: $($health.status)"
    }
    Write-Host "[OK] /health respondeu status=ok; estado inicial do catálogo=$($health.catalog.state)"

    while ($health.catalog.state -in @("idle", "running") -and (Get-Date) -lt $deadline) {
        Start-Sleep -Seconds 2
        try {
            $health = Invoke-RestMethod -Uri ("http://127.0.0.1:{0}/health" -f $Port) -TimeoutSec 5
        } catch {
            throw "A API deixou de responder enquanto o catálogo era preparado: $($_.Exception.Message)"
        }
    }

    if ($health.catalog.state -eq "failed") {
        throw "Preparação offline do catálogo falhou: $($health.catalog.error)"
    }
    if ($health.catalog.state -notin @("ready", "skipped")) {
        throw "Preparação offline do catálogo não terminou dentro do limite: $($health.catalog.state)"
    }
    Write-Host "[OK] /health confirmou catálogo=$($health.catalog.state)."
    Write-Host "[PASS] Backend empacotado respondeu e carregou os recursos offline." -ForegroundColor Green
} finally {
    if ($process -and -not $process.HasExited) {
        Stop-Process -Id $process.Id -Force -ErrorAction SilentlyContinue
        [void]$process.WaitForExit(5000)
    }

    if ($null -eq $oldApiPort) { Remove-Item Env:API_PORT -ErrorAction SilentlyContinue } else { $env:API_PORT = $oldApiPort }
    if ($null -eq $oldDataDir) { Remove-Item Env:VULNIX_DATA_DIR -ErrorAction SilentlyContinue } else { $env:VULNIX_DATA_DIR = $oldDataDir }

    if ($KeepTempData) {
        Write-Host "[INFO] Dados temporários preservados para diagnóstico: $TempDataDir" -ForegroundColor Yellow
    } elseif (Test-Path -LiteralPath $TempDataDir) {
        Remove-Item -LiteralPath $TempDataDir -Recurse -Force -ErrorAction SilentlyContinue
    }
}
