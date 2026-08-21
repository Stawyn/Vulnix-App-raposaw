[CmdletBinding()]
param()

$ErrorActionPreference = "Continue"

$RootDir = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot "..\.."))
$ToolsDir = Join-Path $RootDir ".build\tools"
$PhpExe = Join-Path $ToolsDir "php\php.exe"
$PhpIni = Join-Path $ToolsDir "php\php.ini"
$NodeExe = Join-Path $ToolsDir "node\node.exe"
$NpmCmd = Join-Path $ToolsDir "node\npm.cmd"
$PythonExe = Join-Path $ToolsDir "python\python.exe"
$ComposerBat = Join-Path $ToolsDir "composer\composer.bat"
$LaravelDir = Join-Path $RootDir "frontend"
$DocsDir = Join-Path $RootDir "vulnix-docs"
$Artisan = Join-Path $LaravelDir "artisan"

. (Join-Path $PSScriptRoot "VulnixConsole.ps1")

$script:PassCount = 0
$script:WarnCount = 0
$script:FailCount = 0
$script:Warnings = @()
$script:Issues = @()

function Add-Pass {
    param([string]$Label, [string]$Detail = "")
    $script:PassCount++
    Write-VxOk $Label $Detail
}

function Add-Warn {
    param([string]$Label)
    $script:WarnCount++
    $script:Warnings += $Label
    Write-VxWarn $Label
}

function Add-Fail {
    param([string]$Label)
    $script:FailCount++
    $script:Issues += $Label
    Write-VxError $Label
}

function Measure-CommandMs {
    param([string]$FilePath, [string[]]$Arguments = @())

    if (-not (Test-Path -LiteralPath $FilePath)) {
        return -1
    }

    $previousPreference = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    $sw = [System.Diagnostics.Stopwatch]::StartNew()
    try {
        & $FilePath @Arguments 1>$null 2>$null
    } catch {
    } finally {
        $sw.Stop()
        $ErrorActionPreference = $previousPreference
    }

    return $sw.ElapsedMilliseconds
}

function Get-FirstOutputLine {
    param([string]$FilePath, [string[]]$Arguments = @("--version"))

    if (-not (Test-Path -LiteralPath $FilePath)) {
        return ""
    }

    try {
        $line = & $FilePath @Arguments 2>&1 | Select-Object -First 1
        if ($null -eq $line) {
            return ""
        }
        return $line.ToString().Trim()
    } catch {
        return ""
    }
}

function Test-TcpPort {
    param(
        [string]$HostName,
        [int]$Port,
        [int]$TimeoutMs = 800
    )

    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $async = $client.BeginConnect($HostName, $Port, $null, $null)
        if (-not $async.AsyncWaitHandle.WaitOne($TimeoutMs, $false)) {
            return $false
        }
        $client.EndConnect($async)
        return $true
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Test-HttpEndpoint {
    param(
        [string]$Url,
        [string]$Label = ""
    )

    if (-not $Label) {
        $Label = $Url
    }

    try {
        $sw = [System.Diagnostics.Stopwatch]::StartNew()
        $response = Invoke-WebRequest -Uri $Url -TimeoutSec 5 -UseBasicParsing
        $sw.Stop()
        Add-Pass $Label "HTTP $($response.StatusCode), $($sw.ElapsedMilliseconds)ms"
    } catch {
        $status = $null
        try {
            if ($_.Exception.Response) {
                $status = [int]$_.Exception.Response.StatusCode
            }
        } catch {
            $status = $null
        }

        if ($status -and $status -lt 500) {
            Add-Pass $Label "HTTP $status"
        } else {
            Add-Fail "$Label falhou: $($_.Exception.Message)"
        }
    }
}

function Get-DirectorySizeMb {
    param([string]$Path)

    if (-not (Test-Path -LiteralPath $Path)) {
        return 0
    }

    $sum = (Get-ChildItem -LiteralPath $Path -Recurse -File -ErrorAction SilentlyContinue |
        Measure-Object -Property Length -Sum).Sum
    if ($null -eq $sum) {
        return 0
    }
    return [math]::Round($sum / 1MB, 0)
}

Write-VxBanner "Benchmark e Diagnostico"
Write-VxInfo "Raiz: $RootDir"
Write-VxInfo "Data: $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')"

Write-VxSection "FERRAMENTAS PORTATEIS"

$toolDefs = @(
    @{ Name = "PHP"; Exe = $PhpExe; Args = @("-r", "echo phpversion();") },
    @{ Name = "Node"; Exe = $NodeExe; Args = @("--version") },
    @{ Name = "npm"; Exe = $NpmCmd; Args = @("--version") },
    @{ Name = "Python"; Exe = $PythonExe; Args = @("--version") },
    @{ Name = "Composer"; Exe = $ComposerBat; Args = @("--version", "--no-ansi") }
)

foreach ($tool in $toolDefs) {
    if (Test-Path -LiteralPath $tool.Exe) {
        $ms = Measure-CommandMs -FilePath $tool.Exe -Arguments $tool.Args
        $version = Get-FirstOutputLine -FilePath $tool.Exe -Arguments $tool.Args
        if ($version.Length -gt 60) {
            $version = $version.Substring(0, 57) + "..."
        }
        Add-Pass "$($tool.Name.PadRight(10)) startup: ${ms}ms" $version
    } else {
        Add-Fail "$($tool.Name) nao encontrado. Rode a opcao [1]."
    }
}

Write-VxSection "EXTENSOES PHP"

if ((Test-Path -LiteralPath $PhpExe) -and (Test-Path -LiteralPath $PhpIni)) {
    $requiredExtensions = @(
        "curl",
        "fileinfo",
        "mbstring",
        "openssl",
        "pdo",
        "pdo_sqlite",
        "sqlite3",
        "tokenizer",
        "xml",
        "zip"
    )

    $loadedExtensions = & $PhpExe -c $PhpIni -m 2>&1 | ForEach-Object {
        $_.ToString().Trim().ToLowerInvariant()
    }
    $missingExtensions = $requiredExtensions | Where-Object { $loadedExtensions -notcontains $_ }

    if ($missingExtensions.Count -eq 0) {
        Add-Pass "Todas as extensoes obrigatorias carregadas" ($requiredExtensions -join ", ")
    } else {
        Add-Fail "Extensoes PHP faltando: $($missingExtensions -join ', ')"
    }
} else {
    Add-Warn "PHP portatil ou php.ini nao encontrado. Extensoes nao testadas."
}

Write-VxSection "MODULOS PYTHON"

$pythonModules = @("fastapi", "uvicorn", "sqlalchemy", "requests", "ipwhois", "playwright")
if (Test-Path -LiteralPath $PythonExe) {
    foreach ($module in $pythonModules) {
        $sw = [System.Diagnostics.Stopwatch]::StartNew()
        & $PythonExe -c "import $module" 1>$null 2>$null
        $sw.Stop()

        if ($LASTEXITCODE -eq 0) {
            Add-Pass $module.PadRight(14) "import OK, $($sw.ElapsedMilliseconds)ms"
        } else {
            Add-Fail "$module nao importou. Rode a opcao [1] ou reinstale requirements do Backend."
        }
    }
} else {
    Add-Warn "Python portatil nao encontrado. Modulos nao testados."
}

Write-VxSection "MOTORES EMPACOTADOS (Tools_bin)"

$nmapExe = Join-Path $RootDir "backend\Tools_bin\nmap\nmap.exe"
$nucleiExe = Join-Path $RootDir "backend\Tools_bin\nuclei\nuclei.exe"
if (Test-Path -LiteralPath $nmapExe) {
    Add-Pass "nmap.exe" $nmapExe
} else {
    Add-Warn "nmap.exe ausente em backend\Tools_bin\nmap (Port Scan)."
}
if (Test-Path -LiteralPath $nucleiExe) {
    Add-Pass "nuclei.exe" $nucleiExe
} else {
    Add-Warn "nuclei.exe ausente. Rode .\vulnix.bat -> [E] (Exploits)."
}
$subfinderExe = Join-Path $RootDir "backend\Tools_bin\subfinder\subfinder.exe"
if (Test-Path -LiteralPath $subfinderExe) {
    Add-Pass "subfinder.exe" $subfinderExe
} else {
    Add-Warn "subfinder.exe ausente. Rode .\vulnix.bat -> [S] (Subdominios)."
}
$owasprLauncher = Join-Path $RootDir "backend\Tools_bin\owaspr\owaspr_start_portable.py"
if (Test-Path -LiteralPath $owasprLauncher) {
    Add-Pass "owaspr launcher" $owasprLauncher
} else {
    Add-Warn "Crawler ausente. Rode scripts\lib\Install-Owaspr.ps1."
}

Write-VxSection "LARAVEL E NATIVEPHP"

if ((Test-Path -LiteralPath $PhpExe) -and (Test-Path -LiteralPath $Artisan)) {
    $sw = [System.Diagnostics.Stopwatch]::StartNew()
    $artisanLines = @(& $PhpExe -c $PhpIni $Artisan --version --no-ansi 2>&1)
    $artisanExitCode = $LASTEXITCODE
    $sw.Stop()
    $artisanOutput = $artisanLines | Select-Object -First 1

    if ($artisanExitCode -eq 0) {
        Add-Pass "artisan --version" "$artisanOutput, $($sw.ElapsedMilliseconds)ms"
    } else {
        Add-Fail "artisan falhou. Verifique vendor/ e .env do Laravel."
    }

    $vendorAutoload = Join-Path $LaravelDir "vendor\autoload.php"
    $envFile = Join-Path $LaravelDir ".env"
    $electronPackage = Join-Path $LaravelDir "vendor\nativephp\desktop\resources\electron\package.json"

    if (Test-Path -LiteralPath $vendorAutoload) {
        Add-Pass "vendor/autoload.php existe"
    } else {
        Add-Fail "vendor/ do Laravel nao instalado."
    }

    if (Test-Path -LiteralPath $envFile) {
        Add-Pass ".env do Laravel existe"
    } else {
        Add-Warn ".env do Laravel ausente. O dev costuma criar automaticamente."
    }

    if (Test-Path -LiteralPath $electronPackage) {
        Add-Pass "NativePHP/Electron instalado"
    } else {
        Add-Warn "NativePHP/Electron ainda nao preparado."
    }
} else {
    Add-Warn "PHP ou artisan nao encontrado. Laravel nao testado."
}

Write-VxSection "BACKEND API"

if (Test-TcpPort -HostName "127.0.0.1" -Port 8001) {
    Test-HttpEndpoint "http://127.0.0.1:8001/health" "/health"
    Test-HttpEndpoint "http://127.0.0.1:8001/docs" "/docs"
    Test-HttpEndpoint "http://127.0.0.1:8001/api/v1/scans" "/api/v1/scans"
    Test-HttpEndpoint "http://127.0.0.1:8001/api/v1/targets" "/api/v1/targets"
} else {
    Add-Warn "Backend nao esta rodando em 127.0.0.1:8001. Normal fora do modo dev. Use [3] ou [7]."
}

Write-VxSection "DOCUMENTACAO"

if (Test-Path -LiteralPath (Join-Path $DocsDir "package.json")) {
    Add-Pass "Pasta vulnix-docs encontrada"

    if (Test-Path -LiteralPath (Join-Path $DocsDir "node_modules\.bin\docusaurus.cmd")) {
        Add-Pass "Dependencias Docusaurus instaladas"
    } else {
        Add-Warn "Dependencias Docusaurus ausentes. Use a opcao [9] para instalar/subir."
    }

    if (Test-TcpPort -HostName "127.0.0.1" -Port 3003) {
        Test-HttpEndpoint "http://127.0.0.1:3003/" "docs localhost:3003"
    } else {
        Add-Warn "Documentacao nao esta rodando em localhost:3003. Use a opcao [9]."
    }
} else {
    Add-Warn "Pasta vulnix-docs nao encontrada."
}

Write-VxSection "DISCO E ARTEFATOS"

$driveRoot = [System.IO.Path]::GetPathRoot($RootDir)
try {
    $driveInfo = New-Object System.IO.DriveInfo($driveRoot)
    $freeGb = [math]::Round($driveInfo.AvailableFreeSpace / 1GB, 1)

    if ($freeGb -ge 5) {
        Add-Pass "Espaco livre em $driveRoot" "${freeGb} GB"
    } elseif ($freeGb -ge 2) {
        Add-Warn "Espaco livre baixo em ${driveRoot}: ${freeGb} GB. Recomendado: 5 GB."
    } else {
        Add-Fail "Espaco insuficiente em ${driveRoot}: ${freeGb} GB. Build precisa de pelo menos 2 GB."
    }
} catch {
    Add-Warn "Nao foi possivel verificar espaco em disco."
}

$buildDir = Join-Path $RootDir ".build"
if (Test-Path -LiteralPath $buildDir) {
    Write-VxInfo ".build: $(Get-DirectorySizeMb $buildDir) MB"
} else {
    Write-VxInfo ".build ainda nao existe"
}

$distDir = Join-Path $RootDir "frontend\nativephp\electron\dist"
if (Test-Path -LiteralPath $distDir) {
    $zip = Get-ChildItem -LiteralPath $distDir -Filter "*.zip" -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTime -Descending |
        Select-Object -First 1

    if ($zip) {
        $zipMb = [math]::Round($zip.Length / 1MB, 1)
        Add-Pass "Build portatil encontrado" "$($zip.Name), ${zipMb} MB"
    } else {
        Write-VxInfo "Nenhum .zip encontrado em dist/"
    }
} else {
    Write-VxInfo "Pasta dist/ nao existe. Build ainda nao rodou."
}

Write-VxSection "RESUMO"

$total = $script:PassCount + $script:WarnCount + $script:FailCount
if ($total -eq 0) {
    $total = 1
}

if ($script:FailCount -eq 0 -and $script:WarnCount -eq 0) {
    Write-Host "  Tudo OK. $script:PassCount/$total verificacoes passaram." -ForegroundColor Green
} else {
    Write-Host "  $script:PassCount/$total verificacoes passaram." -ForegroundColor White

    if ($script:Warnings.Count -gt 0) {
        Write-Host ""
        Write-Host "  Avisos ($($script:Warnings.Count)):" -ForegroundColor Yellow
        foreach ($warning in $script:Warnings) {
            Write-Host "    [!] $warning" -ForegroundColor Yellow
        }
    }

    if ($script:Issues.Count -gt 0) {
        Write-Host ""
        Write-Host "  Falhas ($($script:Issues.Count)):" -ForegroundColor Red
        foreach ($issue in $script:Issues) {
            Write-Host "    [x] $issue" -ForegroundColor Red
        }
    }
}

Write-Host ""
Write-VxDivider

if ($script:FailCount -gt 0) {
    exit 1
}

exit 0
