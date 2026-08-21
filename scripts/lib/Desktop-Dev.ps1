param(
    [string]$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path
)

$ErrorActionPreference = "Stop"
$ProjectRoot = [System.IO.Path]::GetFullPath($ProjectRoot.Trim('"'))

. (Join-Path $PSScriptRoot "VulnixConsole.ps1")

$logsDir                = Join-Path $ProjectRoot ".build\logs"
$bootstrapScript        = Join-Path $ProjectRoot "scripts\bootstrap-build.bat"
$ensureLaravelEnvScript = Join-Path $ProjectRoot "scripts\ensure-laravel-env.bat"
$nativePrepareScript    = Join-Path $ProjectRoot "scripts\nativephp-prepare.bat"
$patchNativeScript      = Join-Path $PSScriptRoot "Patch-NativeElectronBuilder.ps1"
$backendLog             = Join-Path $logsDir "backend-dev.log"
$backendErrorLog        = Join-Path $logsDir "backend-dev.err.log"
$viteLog                = Join-Path $logsDir "vite-dev.log"
$viteErrorLog           = Join-Path $logsDir "vite-dev.err.log"
$backendPython          = Join-Path $ProjectRoot ".build\tools\python\python.exe"
$phpExe                 = Join-Path $ProjectRoot ".build\tools\php\php.exe"
$phpIni                 = Join-Path $ProjectRoot ".build\tools\php\php.ini"
$npmExe                 = Join-Path $ProjectRoot ".build\tools\node\npm.cmd"
$nodeExe                = Join-Path $ProjectRoot ".build\tools\node\node.exe"
$backendDir             = Join-Path $ProjectRoot "backend"
$requirementsFile       = Join-Path $backendDir "requirements.txt"
$laravelDir             = Join-Path $ProjectRoot "frontend"
$laravelVendorAutoload  = Join-Path $laravelDir "vendor\autoload.php"
$electronDir            = Join-Path $laravelDir "vendor\nativephp\desktop\resources\electron"
$electronPackageJson    = Join-Path $electronDir "package.json"
$electronCrossEnv       = Join-Path $electronDir "node_modules\.bin\cross-env.cmd"
$viteCmd                = Join-Path $laravelDir "node_modules\.bin\vite.cmd"
$hotFile                = Join-Path $laravelDir "public\hot"

New-Item -ItemType Directory -Path $logsDir -Force | Out-Null

function Test-TcpPort {
    param([string]$HostName, [int]$Port, [int]$TimeoutMs = 1000)
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $async = $client.BeginConnect($HostName, $Port, $null, $null)
        if (-not $async.AsyncWaitHandle.WaitOne($TimeoutMs, $false)) { return $false }
        $client.EndConnect($async)
        return $true
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Test-BackendHealth {
    try {
        $response = Invoke-RestMethod -Uri "http://127.0.0.1:8001/health" -TimeoutSec 3
        return ($response.status -eq "ok" -and $response.service -eq "vulnix-scanning-engine")
    } catch {
        return $false
    }
}

function Get-ListeningProcessIds {
    param([int]$Port)

    $ids = New-Object 'System.Collections.Generic.List[int]'
    try {
        $lines = & netstat.exe -ano 2>$null
        foreach ($line in $lines) {
            if ($line -match "^\s*TCP\s+\S+:$Port\s+\S+\s+LISTENING\s+(\d+)\s*$") {
                $listenerPid = [int]$Matches[1]
                if (-not $ids.Contains($listenerPid)) {
                    $ids.Add($listenerPid)
                }
            }
        }
    } catch { }

    return $ids.ToArray()
}

function Stop-StaleVulnixBackendListeners {
    param([int]$Port, [string]$ExpectedPython)

    $expected = [System.IO.Path]::GetFullPath($ExpectedPython)
    $listeners = @(Get-ListeningProcessIds -Port $Port)
    if ($listeners.Count -eq 0) {
        return
    }

    foreach ($listenerPid in $listeners) {
        $process = Get-Process -Id $listenerPid -ErrorAction SilentlyContinue
        if (-not $process) {
            continue
        }

        $processPath = $null
        try {
            $processPath = [System.IO.Path]::GetFullPath($process.Path)
        } catch { }

        if ($processPath -eq $expected) {
            Write-VxWarn "Encerrando backend Vulnix antigo na porta ${Port} (PID $listenerPid)."
            Stop-ProcessTree -ProcessId $listenerPid
            continue
        }

        Write-VxError "A porta ${Port} esta ocupada por outro processo (PID ${listenerPid}: $($process.ProcessName))."
        Write-VxInfo "Feche esse processo ou altere a porta antes de abrir o Vulnix."
        exit 1
    }

    for ($i = 0; $i -lt 20; $i++) {
        Start-Sleep -Milliseconds 250
        if (-not (Test-TcpPort -HostName "127.0.0.1" -Port $Port -TimeoutMs 250)) {
            return
        }
    }
}

function Invoke-CheckedCommand {
    param([string]$FilePath, [string[]]$Arguments = @(), [string]$WorkingDirectory = "")
    $previousErrorAction = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    try {
        if ($WorkingDirectory) {
            Push-Location $WorkingDirectory
            try { & $FilePath @Arguments } finally { Pop-Location }
        } else {
            & $FilePath @Arguments
        }
        if ($LASTEXITCODE -ne 0) {
            throw "Comando falhou com codigo ${LASTEXITCODE}: $FilePath $($Arguments -join ' ')"
        }
    } finally {
        $ErrorActionPreference = $previousErrorAction
    }
}

function Stop-ProcessTree {
    param([int]$ProcessId)
    if (-not $ProcessId) { return }
    try {
        $children = Get-CimInstance Win32_Process -Filter "ParentProcessId=$ProcessId" -ErrorAction SilentlyContinue
        foreach ($child in $children) { Stop-ProcessTree -ProcessId $child.ProcessId }
    } catch { }
    Stop-Process -Id $ProcessId -Force -ErrorAction SilentlyContinue
}

# ─────────────────────────────────────────────────
Write-VxBanner "Modo Dev Desktop"

Write-VxSection "PREPARACAO"

# Fast-path: se todos os binarios essenciais ja existem, pula o bootstrap completo.
# O bootstrap e caro (verifica versoes, reconfigura php.ini, etc.) e so e necessario
# na primeira instalacao ou quando algo esta quebrado.
$bundledPythonScript = Join-Path $PSScriptRoot "BundledPython.ps1"
. $bundledPythonScript

$requiredTools = @($backendPython, $phpExe, $phpIni, $npmExe, $nodeExe)
$allToolsExist = $true
foreach ($tool in $requiredTools) {
    if (-not (Test-Path -LiteralPath $tool)) { $allToolsExist = $false; break }
}

if ($allToolsExist) {
    if (Test-BundledPythonPip -Exe $backendPython) {
        Write-VxOk "Ferramentas portateis OK (modo rapido - use [1] para reinstalar)"
    } else {
        Write-VxWarn "Python sem pip detectado no modo rapido."
        Ensure-BundledPython -Root $ProjectRoot -AllowBootstrap
        Write-VxOk "Ferramentas portateis OK"
    }
} else {
    Write-VxStep "Ferramentas faltando. Executando bootstrap..."
    . (Join-Path $PSScriptRoot "FilesystemHelpers.ps1")
    Stop-ProcessesUnderDirectory -DirectoryPath (Join-Path $ProjectRoot ".build\tools\python")
    & $bootstrapScript
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

    foreach ($tool in $requiredTools) {
        if (-not (Test-Path -LiteralPath $tool)) {
            Write-VxError "Ferramenta nao encontrada apos bootstrap: $tool"
            exit 1
        }
    }
    Write-VxOk "Ferramentas portateis OK"
}

$env:PHPRC              = Split-Path -Parent $phpIni
$env:PATH               = "$(Split-Path -Parent $phpExe);$(Join-Path $ProjectRoot '.build\tools\composer');$(Split-Path -Parent $npmExe);$(Split-Path -Parent $backendPython);$env:PATH"
$env:COMPOSER_HOME      = Join-Path $ProjectRoot ".build\composer-home"
$env:COMPOSER_CACHE_DIR = Join-Path $ProjectRoot ".build\composer-cache"
$env:NPM_CONFIG_CACHE   = Join-Path $ProjectRoot ".build\npm-cache"
$env:NPM_CONFIG_UPDATE_NOTIFIER = "false"
$env:NATIVEPHP_WINDOWS_SIGN     = "false"
$env:CI                         = "true"
$env:LARAVEL_BYPASS_ENV_CHECK   = "1"

# Auditoria web usa o executável escolhido pelo usuário quando ele está no
# Desktop. Builds empacotados podem substituir isso por Tools_bin ou por um
# override BURP_EXECUTABLE_PATH explícito.
if ([string]::IsNullOrWhiteSpace($env:BURP_EXECUTABLE_PATH)) {
    $burpCandidate = Join-Path ([Environment]::GetFolderPath("Desktop")) "BurpSuiteAPI.exe"
    if (Test-Path -LiteralPath $burpCandidate) {
        $env:BURP_EXECUTABLE_PATH = $burpCandidate
    }
}

# Alguns shells deixam `Path` e `PATH` duplicados no mesmo processo.
# O Start-Process do PowerShell 5.1 quebra ao montar o ambiente nesse caso.
$currentPath = $env:PATH
[System.Environment]::SetEnvironmentVariable("PATH", $null, "Process")
$env:Path = $currentPath

Write-VxStep "Conferindo ambiente Laravel..."
Invoke-CheckedCommand -FilePath $ensureLaravelEnvScript

if (-not (Test-Path -LiteralPath $viteCmd)) {
    Write-VxStep "Instalando dependencias frontend do Laravel..."
    Invoke-CheckedCommand -FilePath $npmExe -Arguments @("install") -WorkingDirectory $laravelDir
}

if (-not (Test-Path -LiteralPath $laravelVendorAutoload) -or -not (Test-Path -LiteralPath $electronPackageJson)) {
    Write-VxStep "Dependencias PHP/NativePHP nao encontradas. Preparando automaticamente..."
    Invoke-CheckedCommand -FilePath $nativePrepareScript
}

if (-not (Test-Path -LiteralPath $electronCrossEnv)) {
    Write-VxStep "Instalando dependencias internas do NativePHP Electron..."
    Invoke-CheckedCommand -FilePath $npmExe -Arguments @("install") -WorkingDirectory $electronDir
}

if (-not (Test-Path -LiteralPath $electronCrossEnv)) {
    Write-VxError "Dependencias internas do NativePHP Electron nao foram instaladas."
    exit 1
}

Invoke-CheckedCommand -FilePath "powershell.exe" -Arguments @(
    "-NoProfile", "-ExecutionPolicy", "Bypass", "-File", $patchNativeScript, "-ProjectRoot", $ProjectRoot
)

$ensureMotorsScript = Join-Path $PSScriptRoot "Ensure-ScanMotors.ps1"
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File $ensureMotorsScript `
    -ProjectRoot $ProjectRoot -InstallMissing -InstallPlaywright
if ($LASTEXITCODE -gt 0) {
    Write-VxWarn "Alguns motores nao estao prontos; o app abrira mesmo assim."
}

# Verifica se os pacotes Python do backend estão instalados
$prevEAP = $ErrorActionPreference
$ErrorActionPreference = "Continue"
& $backendPython -c "import fastapi, uvicorn, sqlalchemy, requests, ipwhois, playwright, google.genai" 2>$null | Out-Null
$pyExitCode = $LASTEXITCODE
$ErrorActionPreference = $prevEAP

if ($pyExitCode -ne 0) {
    Write-VxStep "Instalando dependencias Python do backend..."
    if (-not (Test-Path -LiteralPath $requirementsFile)) {
        Write-VxError "requirements.txt nao encontrado em: $requirementsFile"
        exit 1
    }

    if (-not (Test-BundledPythonPip -Exe $backendPython)) {
        Ensure-BundledPython -Root $ProjectRoot -AllowBootstrap
    }
    
    Write-VxStep "Atualizando ferramentas de build do Python (setuptools, wheel)..."
    & $backendPython -m pip install --upgrade pip setuptools wheel --no-warn-script-location -q
    

    & $backendPython -m pip install -r $requirementsFile --no-warn-script-location -q
    if ($LASTEXITCODE -ne 0) {
        Write-VxError "Falha ao instalar dependencias Python. Veja o log acima."
        exit $LASTEXITCODE
    }
    Write-VxOk "Dependencias Python instaladas"
}
Write-VxOk "Ambiente pronto"

# ─────────────────────────────────────────────────
Write-VxSection "INICIANDO SERVICOS"

$playwrightBrowsers = Join-Path $ProjectRoot ".build\playwright-browsers"
$env:PLAYWRIGHT_BROWSERS_PATH = $playwrightBrowsers
if (-not (Test-Path -LiteralPath $playwrightBrowsers)) {
    New-Item -ItemType Directory -Path $playwrightBrowsers -Force | Out-Null
}

Write-VxStep "Iniciando backend FastAPI em segundo plano..."
Write-VxInfo "Log: $backendLog"

$startedAt   = Get-Date
$viteProcess = $null
$backendArgs = @('-m', 'uvicorn', 'app.main:app', '--host', '127.0.0.1', '--port', '8001')

if ($env:VULNIX_BACKEND_RELOAD -eq "1") {
    $backendArgs += @(
        '--reload',
        '--reload-dir', 'app',
        '--reload-dir', 'scripts',
        '--reload-exclude', 'venv/*',
        '--reload-exclude', '../.build/*'
    )
    Write-VxInfo "Backend com reload restrito habilitado por VULNIX_BACKEND_RELOAD=1"
}

foreach ($logFile in @($backendLog, $backendErrorLog, $viteLog, $viteErrorLog)) {
    if (Test-Path -LiteralPath $logFile) {
        Clear-Content -LiteralPath $logFile -ErrorAction SilentlyContinue
    } else {
        New-Item -ItemType File -Path $logFile -Force | Out-Null
    }
}

$backendProcess = $null
Stop-StaleVulnixBackendListeners -Port 8001 -ExpectedPython $backendPython

if (Test-BackendHealth) {
    $backendReady = $true
    Write-VxOk "Backend Vulnix ja respondeu em http://127.0.0.1:8001"
} else {
    if (Test-TcpPort -HostName "127.0.0.1" -Port 8001 -TimeoutMs 500) {
        Write-VxError "A porta 8001 esta aberta, mas /health nao respondeu como Vulnix."
        Write-VxInfo "Feche o processo que esta usando a porta 8001 e tente novamente."
        exit 1
    }

    $backendProcess = Start-Process `
        -FilePath $backendPython `
        -ArgumentList $backendArgs `
        -WorkingDirectory $backendDir `
        -RedirectStandardOutput $backendLog `
        -RedirectStandardError $backendErrorLog `
        -WindowStyle Hidden `
        -PassThru
}

try {
    if (-not $backendReady) {
        $backendReady = $false
    }
    $backendWaitSeconds = 180
    if (-not $backendReady) {
        for ($i = 0; $i -le $backendWaitSeconds; $i++) {
            if ($backendProcess -and $backendProcess.HasExited) {
                break
            }

            if (Test-BackendHealth) {
                $backendReady = $true
                break
            }

            $backendDetail = if (Test-TcpPort -HostName "127.0.0.1" -Port 8001 -TimeoutMs 250) { "porta aberta, aguardando /health" } else { "porta :8001" }
            Write-VxLoadingBar -Message "Aguardando backend FastAPI" -Elapsed $i -Total $backendWaitSeconds -Detail $backendDetail
            Start-Sleep -Seconds 1
        }
    }
    Clear-VxLoadingLine

    if ($backendReady) {
        Write-VxOk "Backend respondeu em http://127.0.0.1:8001"
    } else {
        Write-VxWarn "Backend ainda nao respondeu. Veja: $backendErrorLog"
    }

    if (Test-Path -LiteralPath $hotFile) {
        Remove-Item -LiteralPath $hotFile -Force -ErrorAction SilentlyContinue
    }

    Write-VxStep "Iniciando Vite em modo dev..."
    Write-VxInfo "Log: $viteLog"

    # Nota: ArgumentList como string unica (nao array) evita que o PS 5.1 adicione
    # aspas extras nos elementos, o que quebra paths com espacos no cmd.exe /s /c.
    $viteProcess = Start-Process `
        -FilePath $env:ComSpec `
        -ArgumentList "/d /s /c `"`"$npmExe`" run dev -- --host 127.0.0.1`"" `
        -WorkingDirectory $laravelDir `
        -RedirectStandardOutput $viteLog `
        -RedirectStandardError $viteErrorLog `
        -WindowStyle Hidden `
        -PassThru

    $viteReady = $false
    $viteWaitSeconds = 45
    for ($i = 0; $i -le $viteWaitSeconds; $i++) {
        if (Test-TcpPort -HostName "127.0.0.1" -Port 5173 -TimeoutMs 1000) {
            $viteReady = $true
            break
        }
        if ($viteProcess.HasExited) { break }
        Write-VxLoadingBar -Message "Aguardando Vite dev server" -Elapsed $i -Total $viteWaitSeconds -Detail "porta :5173"
        Start-Sleep -Seconds 1
    }
    Clear-VxLoadingLine

    if ($viteReady) {
        Write-VxOk "Vite dev respondeu em http://127.0.0.1:5173"
    } else {
        Write-VxWarn "Vite ainda nao respondeu. Veja: $viteLog"
    }

    Write-Host ""
    Write-Host "  ============================================" -ForegroundColor DarkCyan
    Write-Host "   App abrindo... Feche a janela para encerrar" -ForegroundColor Green
    Write-Host "  ============================================" -ForegroundColor DarkCyan
    Write-Host ""

    $env:PATH = "$electronDir\node_modules\.bin;$env:PATH"
    Push-Location $laravelDir
    try {
        & $phpExe -c $phpIni artisan native:run --no-dependencies --no-interaction
    } finally {
        Pop-Location
    }
    exit $LASTEXITCODE
} finally {
    Write-VxStep "Encerrando Vite dev..."
    if ($viteProcess -and -not $viteProcess.HasExited) {
        Stop-ProcessTree -ProcessId $viteProcess.Id
    }
    if (Test-Path -LiteralPath $nodeExe) {
        Get-Process node -ErrorAction SilentlyContinue |
            Where-Object { $_.Path -eq $nodeExe -and $_.StartTime -ge $startedAt.AddSeconds(-2) } |
            Stop-Process -Force -ErrorAction SilentlyContinue
    }

    Write-VxStep "Encerrando backend dev..."
    if ($backendProcess -and -not $backendProcess.HasExited) {
        Stop-Process -Id $backendProcess.Id -Force -ErrorAction SilentlyContinue
    }
    if (Test-Path -LiteralPath $backendPython) {
        Get-Process python -ErrorAction SilentlyContinue |
            Where-Object { $_.Path -eq $backendPython -and $_.StartTime -ge $startedAt.AddSeconds(-2) } |
            Stop-Process -Force -ErrorAction SilentlyContinue
    }
    Write-VxDone "Sessao dev encerrada."
}
