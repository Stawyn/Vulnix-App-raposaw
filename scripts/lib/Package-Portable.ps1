[CmdletBinding()]
param(
    [switch]$SkipBuild,
    [switch]$DryRun
)

$ErrorActionPreference = "Stop"

$ProjectRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot "..\.."))
Set-Location $ProjectRoot

. (Join-Path $PSScriptRoot "VulnixConsole.ps1")
. (Join-Path $PSScriptRoot "FilesystemHelpers.ps1")
. (Join-Path $PSScriptRoot "ArchiveHelpers.ps1")

$PhpExe = Join-Path $ProjectRoot ".build\tools\php\php.exe"
$NpmCmd = Join-Path $ProjectRoot ".build\tools\node\npm.cmd"
$FrontendDir = Join-Path $ProjectRoot "frontend"
$DbPath = Join-Path $ProjectRoot "Backend\var\vulnix.db"
$DistDir = Join-Path $ProjectRoot "dist"
$PrepareNativeBackendScript = Join-Path $PSScriptRoot "Prepare-NativeBackend.ps1"

function Test-PortableComponent {
    param(
        [string]$Label,
        [string]$Path
    )

    $ok = Test-Path -LiteralPath $Path
    if ($ok) {
        Write-VxOk $Label
    } else {
        Write-VxWarn "$Label ausente. Prepare o componente antes de empacotar."
    }
    return $ok
}

function Invoke-SqliteCheckpoint {
    if (-not (Test-Path -LiteralPath $DbPath)) {
        Write-VxWarn "Banco nao encontrado; dados de demonstracao nao serao incluidos."
        return
    }

    if (-not (Test-Path -LiteralPath $PhpExe)) {
        Write-VxWarn "PHP portatil ausente; nao foi possivel consolidar o SQLite."
        return
    }

    $checkpointScript = Join-Path $env:TEMP ("vulnix-db-checkpoint-{0}.php" -f [guid]::NewGuid().ToString('N'))

    $checkpointPhp = @'
<?php
$dbPath = $argv[1] ?? '';
if ($dbPath === '') {
    fwrite(STDERR, 'Caminho do banco ausente.');
    exit(1);
}

try {
    $pdo = new PDO('sqlite:' . str_replace('\\', '/', $dbPath));
    $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE);');
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage());
    exit(1);
}
'@
    $utf8NoBom = New-Object System.Text.UTF8Encoding $false
    [System.IO.File]::WriteAllText($checkpointScript, $checkpointPhp, $utf8NoBom)

    Write-VxStep "Consolidando banco de dados (mantendo dados de apresentacao)..."
    try {
        & $PhpExe $checkpointScript $DbPath 2>&1 | Out-Null
        if ($LASTEXITCODE -ne 0) {
            throw "Falha ao consolidar Backend\var\vulnix.db (codigo $LASTEXITCODE)"
        }
    } finally {
        Remove-Item -LiteralPath $checkpointScript -Force -ErrorAction SilentlyContinue
    }

    foreach ($suffix in @('-wal', '-shm', '-journal')) {
        $sidecar = "$DbPath$suffix"
        if (Test-Path -LiteralPath $sidecar) {
            Remove-Item -LiteralPath $sidecar -Force -ErrorAction SilentlyContinue
        }
    }

    Write-VxOk "Banco consolidado" -Detail (Split-Path -Leaf $DbPath)
}

Write-VxBanner "Empacotar Vulnix portatil (ZIP)"

if ($DryRun) {
    Write-VxWarn "Modo simulacao: nenhum arquivo sera alterado."
}

Write-VxSection "PARAR PROCESSOS"
if (-not $DryRun) {
    Stop-ProcessesUnderDirectory -DirectoryPath $ProjectRoot
    Write-VxOk "Processos do projeto encerrados"
} else {
    Write-VxInfo "[simulacao] Encerraria processos em $ProjectRoot"
}

Write-VxSection "PREPARAR PASTA"
if ($DryRun) {
    Write-VxInfo "[simulacao] Rodaria Clean-Cache.ps1 -Package"
} else {
    & (Join-Path $PSScriptRoot "Clean-Cache.ps1") -Package
}

Write-VxSection "AMBIENTE E DADOS"
if (-not $DryRun) {
    & (Join-Path $PSScriptRoot "Ensure-LaravelEnv.ps1") | Out-Null
    Invoke-SqliteCheckpoint
} else {
    Write-VxInfo "[simulacao] Garantiria .env e checkpoint do SQLite"
}

Write-VxSection "BACKEND PORTATIL COMPILADO"
if ($DryRun) {
    Write-VxInfo "[simulacao] Geraria os executaveis compilados em frontend\extras\backend"
} else {
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $PrepareNativeBackendScript -ProjectRoot $ProjectRoot
    if ($LASTEXITCODE -ne 0) {
        throw "Falha ao preparar o backend portatil (codigo $LASTEXITCODE)"
    }
    Write-VxOk "Backend compilado" "frontend\extras\backend"
}

Write-VxSection "VERIFICAR COMPONENTES"
$checks = @(
    @{ Label = "PHP portatil"; Path = $PhpExe },
    @{ Label = "Node portatil"; Path = $NpmCmd },
    @{ Label = "Python portatil"; Path = (Join-Path $ProjectRoot ".build\tools\python\python.exe") },
    @{ Label = "Composer"; Path = (Join-Path $ProjectRoot ".build\tools\composer\composer.phar") },
    @{ Label = "Vendor Laravel"; Path = (Join-Path $FrontendDir "vendor\autoload.php") },
    @{ Label = "Node modules"; Path = (Join-Path $FrontendDir "node_modules") },
    @{ Label = "Banco SQLite"; Path = $DbPath },
    @{ Label = "Nmap"; Path = (Join-Path $ProjectRoot "backend\Tools_bin\nmap\nmap.exe") },
    @{ Label = "Nuclei"; Path = (Join-Path $ProjectRoot "backend\Tools_bin\nuclei\nuclei.exe") },
    @{ Label = "Subfinder"; Path = (Join-Path $ProjectRoot "backend\Tools_bin\subfinder\subfinder.exe") },
    @{ Label = "Auditoria web"; Path = (Join-Path $ProjectRoot "backend\Tools_bin\burp\BurpSuiteAPI.exe") },
    @{ Label = "Backend compilado"; Path = (Join-Path $FrontendDir "extras\backend\vulnix-api.exe") },
    @{ Label = "SAST compilado"; Path = (Join-Path $FrontendDir "extras\backend\vulnix-sast.exe") }
)

$missing = 0
foreach ($check in $checks) {
    if (-not (Test-PortableComponent -Label $check.Label -Path $check.Path)) {
        $missing++
    }
}

if ($missing -gt 0) {
    Write-VxWarn "$missing componente(s) ausente(s). O ZIP ainda sera gerado, mas no destino rode vulnix.bat -> [1] e instale motores faltantes."
}

Write-VxSection "COMPILAR ASSETS DO FRONTEND"
if ($SkipBuild) {
    Write-VxWarn "Build ignorado (--SkipBuild)."
} elseif ($DryRun) {
    Write-VxInfo "[simulacao] Rodaria npm run build em frontend"
} elseif (-not (Test-Path -LiteralPath $NpmCmd)) {
    Write-VxWarn "npm portatil ausente; public/build precisa existir para UI offline."
} else {
    Write-VxStep "npm run build"
    Push-Location $FrontendDir
    try {
        & $NpmCmd run build
        if ($LASTEXITCODE -ne 0) {
            throw "npm run build falhou com codigo $LASTEXITCODE"
        }
        Write-VxOk "Assets compilados" "frontend\public\build"
    } finally {
        Pop-Location
    }
}

if (-not $DryRun -and -not (Test-Path -LiteralPath (Join-Path $FrontendDir "public\build\manifest.json"))) {
    Write-VxWarn "manifest.json ausente. Rode vulnix.bat -> [1] e tente novamente."
}

Write-VxSection "GERAR ZIP"
$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$zipName = "Vulnix-portable-$stamp.zip"
$zipPath = Join-Path $DistDir $zipName
$rootName = "Vulnix"

if ($DryRun) {
    Write-VxInfo "[simulacao] Criaria $zipPath"
    Write-VxDone "Simulacao concluida."
    exit 0
}

Write-VxStep "Compactando projeto (pode levar varios minutos)..."
$created = New-ZipProjectPortable `
    -ProjectRoot $ProjectRoot `
    -DestinationPath $zipPath `
    -RootFolderName $rootName

$sizeMb = [math]::Round((Get-Item -LiteralPath $created).Length / 1MB, 1)
Write-VxOk "ZIP criado" $created
Write-VxOk "Tamanho" "${sizeMb} MB"
Write-Host ""
Write-VxInfo "No outro PC: extraia, abra a pasta Vulnix e execute vulnix.bat -> [3]."
Write-VxInfo "Leia PACOTE-LEIA-ME.txt dentro do ZIP."
Write-VxDone "Pacote portatil pronto."
