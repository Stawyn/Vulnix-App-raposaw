# Documentação leiga: documentacao-leiga/build/01_SCRIPTS_POWERSHELL.md
[CmdletBinding()]
param(
    [string]$ToolsDir = "",
    [string]$PhpUrl = "",
    [string]$PhpManifestUrl = "https://downloads.php.net/~windows/releases/releases.json",
    [string]$PhpBranch = "8.4",
    [string]$ComposerUrl = "https://getcomposer.org/download/2.9.7/composer.phar",
    [string]$NodeUrl = "https://nodejs.org/dist/v24.15.0/node-v24.15.0-win-x64.zip",
    [string]$PythonUrl = "https://www.python.org/ftp/python/3.12.10/python-3.12.10-embed-amd64.zip",
    [string]$PythonInstallerUrl = "https://www.python.org/ftp/python/3.12.10/python-3.12.10-amd64.exe",
    [string]$GetPipUrl = "https://bootstrap.pypa.io/get-pip.py",
    [switch]$Force
)

$ErrorActionPreference = "Stop"
$RootDir = Resolve-Path (Join-Path $PSScriptRoot "..\..")
. (Join-Path $PSScriptRoot "ArchiveHelpers.ps1")
. (Join-Path $PSScriptRoot "FilesystemHelpers.ps1")
. (Join-Path $PSScriptRoot "VulnixConsole.ps1")
$buildRuntimeLibrary = Join-Path $PSScriptRoot "BuildRuntime.ps1"
if (Test-Path -LiteralPath $buildRuntimeLibrary) {
    . $buildRuntimeLibrary
}

$usingDefaultToolsDir = [string]::IsNullOrWhiteSpace($ToolsDir)
if (-not $ToolsDir) {
    $ToolsDir = Join-Path $RootDir ".build\tools"
}

$RootFull = [System.IO.Path]::GetFullPath($RootDir.ProviderPath).TrimEnd('\')
$ToolsFull = [System.IO.Path]::GetFullPath($ToolsDir).TrimEnd('\')
if ($ToolsFull -eq $RootFull -or -not $ToolsFull.StartsWith("$RootFull\.build\", [System.StringComparison]::OrdinalIgnoreCase)) {
    throw "ToolsDir precisa ficar dentro de .build para evitar sobrescrever arquivos importantes. Valor recebido: $ToolsDir"
}

# ── Verificacao: caminho com espaco ou acento ─────────────────────────────────
# Nota: \uXXXX dentro de [] nao funciona no PowerShell 5 como escape Unicode.
# Usar \xXX (que SI funciona) e verificacao separada para espacos.
$hasSpace   = $RootFull -match '\s'
$hasNonAscii = $RootFull -match '[^\x00-\x7F]'
if ($hasSpace -or $hasNonAscii) {
    Write-Warning "AVISO: O caminho do projeto contem espacos ou caracteres especiais:"
    Write-Warning "  $RootFull"
    Write-Warning "Algumas ferramentas (PHP, Node, PyInstaller) podem ter comportamento inesperado."
    Write-Warning "Se ocorrerem erros, mova o projeto para um caminho sem espacos (ex: C:\Vulnix)"
}

# ── Verificacao: espaco em disco (minimo 2 GB) ────────────────────────────────
try {
    $driveRoot = [System.IO.Path]::GetPathRoot($RootFull)
    $disk = New-Object System.IO.DriveInfo($driveRoot)
    if ($disk.AvailableFreeSpace -lt 2GB) {
        $freeGB = [math]::Round($disk.AvailableFreeSpace / 1GB, 1)
        Write-Warning "Apenas ${freeGB}GB livres em $driveRoot. O build completo precisa de pelo menos 2 GB."
    }
} catch { }

$DownloadsDir = Join-Path $ToolsFull "downloads"
$OfflineDir = Join-Path $RootDir "scripts\offline"
$PhpDir = Join-Path $ToolsFull "php"
$NodeDir = Join-Path $ToolsFull "node"
$PythonDir = Join-Path $ToolsFull "python"
$ComposerDir = Join-Path $ToolsFull "composer"
$PhpZip = Join-Path $DownloadsDir "php-portable.zip"
$NodeZip = Join-Path $DownloadsDir "node-portable.zip"
$PythonZip = Join-Path $DownloadsDir "python-embed.zip"
$PythonInstaller = Join-Path $DownloadsDir "python-installer.exe"
$GetPipScript = Join-Path $DownloadsDir "get-pip.py"
$OfflinePipWheelsDir = Join-Path $OfflineDir "python-wheels"
$DownloadedPipWheelsDir = Join-Path $DownloadsDir "python-wheels"
$ComposerPhar = Join-Path $ComposerDir "composer.phar"
$ComposerBat = Join-Path $ComposerDir "composer.bat"
$ComposerShaUrl = "$ComposerUrl.sha256sum"
$ComposerShaPath = "$ComposerPhar.sha256"
$RequiredPhpExtensions = @("curl", "fileinfo", "mbstring", "openssl", "pdo", "pdo_sqlite", "sqlite3", "tokenizer", "xml", "zip")
$PhpReleaseBaseUrl = "https://downloads.php.net/~windows/releases"

function Download-File {
    param(
        [string]$Url,
        [string]$Destination,
        [int]$MaxRetries = 3,
        [int]$TimeoutSec = 180
    )

    New-Item -ItemType Directory -Path (Split-Path -Parent $Destination) -Force | Out-Null
    $attempt = 0
    while ($attempt -lt $MaxRetries) {
        $attempt++
        try {
            Write-Host "Baixando $Url (tentativa $attempt/$MaxRetries)..."
            Invoke-WebRequest -Uri $Url -OutFile $Destination -UseBasicParsing -TimeoutSec $TimeoutSec
            Write-Host "Download concluido."
            return
        } catch {
            if ($attempt -ge $MaxRetries) {
                throw "Falha ao baixar '$Url' apos $MaxRetries tentativas: $($_.Exception.Message)"
            }
            $wait = [math]::Pow(2, $attempt)  # 2, 4, 8 segundos
            Write-Warning "Falha na tentativa $attempt. Aguardando ${wait}s antes de tentar novamente..."
            Start-Sleep -Seconds $wait
        }
    }
}

function Get-ToolFile {
    param(
        [string]$Url,
        [string]$Destination,
        [string]$OfflineName = ""
    )

    if (-not $OfflineName) {
        $OfflineName = [System.IO.Path]::GetFileName(([Uri]$Url).AbsolutePath)
    }

    # 1. Cache offline (scripts\offline\) — prioridade maxima
    $offlinePath = Join-Path $OfflineDir $OfflineName
    if (Test-Path -LiteralPath $offlinePath) {
        New-Item -ItemType Directory -Path (Split-Path -Parent $Destination) -Force | Out-Null
        Write-Host "Usando arquivo local $offlinePath"
        Copy-Item -LiteralPath $offlinePath -Destination $Destination -Force
        return
    }

    # 2. Zip ja baixado em downloads\ (evita re-download em re-instalacoes)
    if (Test-Path -LiteralPath $Destination) {
        $sizeMB = [math]::Round((Get-Item $Destination).Length / 1MB, 1)
        Write-Host "Usando download em cache: $([System.IO.Path]::GetFileName($Destination)) (${sizeMB} MB)"
        return
    }

    # 3. Sem cache local: verificar conectividade antes de tentar
    Write-Host "Baixando '$OfflineName'..."
    $testConnection = Test-Connection -ComputerName 8.8.8.8 -Count 1 -Quiet -ErrorAction SilentlyContinue
    if (-not $testConnection) {
        throw "Sem conexao com a internet e sem cache offline para '$OfflineName'.`nCrie o cache com: .\vulnix.bat -> opcao 6 (Criar cache offline)"
    }

    Download-File -Url $Url -Destination $Destination
}

function Resolve-PhpRelease {
    param(
        [string]$OverrideUrl,
        [string]$ManifestUrl,
        [string]$PreferredBranch,
        [string]$OfflineDirectory
    )

    # O cache offline continua sendo a primeira opção, inclusive para builds sem rede.
    $stableOffline = Join-Path $OfflineDirectory "php-portable.zip"
    if (Test-Path -LiteralPath $stableOffline) {
        return [pscustomobject]@{
            Url          = ""
            OfflineName  = "php-portable.zip"
            Sha256       = ""
            Version      = "offline-cache"
        }
    }

    # Compatibilidade com caches criados por versões antigas do bootstrap.
    $legacyOffline = Get-ChildItem -LiteralPath $OfflineDirectory -Filter "php-*-nts-Win32-*.zip" -File -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTime -Descending |
        Select-Object -First 1
    if ($legacyOffline) {
        return [pscustomobject]@{
            Url          = ""
            OfflineName  = $legacyOffline.Name
            Sha256       = ""
            Version      = "offline-cache"
        }
    }

    if ($OverrideUrl) {
        return [pscustomobject]@{
            Url          = $OverrideUrl
            OfflineName  = "php-portable.zip"
            Sha256       = ""
            Version      = "override"
        }
    }

    try {
        $manifest = Invoke-RestMethod -Uri $ManifestUrl -UseBasicParsing -TimeoutSec 30
        $release = $null

        if ($PreferredBranch) {
            $preferred = $manifest.PSObject.Properties |
                Where-Object { $_.Name -eq $PreferredBranch } |
                Select-Object -First 1
            if ($preferred -and $preferred.Value.'nts-vs17-x64'.zip.path) {
                $release = $preferred
            } else {
                Write-VxWarn "PHP $PreferredBranch nao esta disponivel no manifesto; usando a linha 8.x mais recente."
            }
        }

        if (-not $release) {
            $release = $manifest.PSObject.Properties |
                Where-Object {
                    $_.Name -match '^8\.\d+$' -and
                    $_.Value.'nts-vs17-x64'.zip.path
                } |
                Sort-Object -Property @{ Expression = { [version]$_.Value.version }; Descending = $true } |
                Select-Object -First 1
        }

        if (-not $release) {
            throw "Nenhum PHP 8.x NTS x64 VS17 encontrado no manifesto."
        }

        $binary = $release.Value.'nts-vs17-x64'.zip
        return [pscustomobject]@{
            Url          = "$PhpReleaseBaseUrl/$($binary.path)"
            OfflineName  = "php-portable.zip"
            Sha256       = [string]$binary.sha256
            Version      = [string]$release.Value.version
        }
    } catch {
        # O alias latest continua estável mesmo quando o manifesto estiver temporariamente indisponivel.
        $fallbackBranch = if ($PreferredBranch) { $PreferredBranch } else { "8.4" }
        Write-VxWarn "Nao consegui consultar o manifesto PHP: $($_.Exception.Message)"
        Write-VxWarn "Usando o alias estavel da linha PHP $fallbackBranch."
        return [pscustomobject]@{
            Url          = "$PhpReleaseBaseUrl/latest/php-$fallbackBranch-nts-Win32-vs17-x64-latest.zip"
            OfflineName  = "php-portable.zip"
            Sha256       = ""
            Version      = "$fallbackBranch-latest"
        }
    }
}

# ── Preparacao do Laravel apos clone limpo ─────────────────────────────────
function Invoke-Checked {
    param(
        [string]$FilePath,
        [string[]]$Arguments,
        [string]$WorkingDirectory = "",
        [string]$ErrorMessage
    )

    if ($WorkingDirectory) {
        Push-Location $WorkingDirectory
    }

    try {
        & $FilePath @Arguments
        if ($LASTEXITCODE -ne 0) {
            throw "$ErrorMessage Codigo: $LASTEXITCODE"
        }
    } finally {
        if ($WorkingDirectory) {
            Pop-Location
        }
    }
}

function Configure-PhpIni {
    param([string]$PhpDirectory)

    $iniPath = Join-Path $PhpDirectory "php.ini"
    $dllExtensions = @(
        "curl",
        "fileinfo",
        "mbstring",
        "openssl",
        "pdo_sqlite",
        "sqlite3",
        "zip"
    )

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
        ""
    )

    foreach ($extension in $dllExtensions) {
        $content += "extension=$extension"
    }

    Set-Content -LiteralPath $iniPath -Value $content -Encoding ASCII
}

function Ensure-VcRedist {
    param([string]$PhpDirectory)

    $vcDlls = @("vcruntime140.dll", "vcruntime140_1.dll", "msvcp140.dll")
    $allPresent = $true
    foreach ($dll in $vcDlls) {
        if (-not (Test-Path -LiteralPath (Join-Path $PhpDirectory $dll))) {
            $allPresent = $false
            break
        }
    }
    if ($allPresent) { return }

    # Try offline cache first
    $vcOfflineDir = Join-Path $OfflineDir "vcredist\x64"
    $legacyVcOfflineDir = Join-Path $OfflineDir "vcredist"
    $vcCacheDir = if (Test-Path -LiteralPath $vcOfflineDir) { $vcOfflineDir } else { $legacyVcOfflineDir }
    if (Test-Path -LiteralPath $vcCacheDir) {
        $copied = 0
        foreach ($dll in $vcDlls) {
            $src = Join-Path $vcCacheDir $dll
            if (Test-Path -LiteralPath $src) {
                Copy-Item -LiteralPath $src -Destination (Join-Path $PhpDirectory $dll) -Force
                $copied++
            }
        }
        if ($copied -eq $vcDlls.Count) {
            Write-Host "VC++ Runtime DLLs copiadas do cache offline."
            return
        }
    }

    # Copy from system
    $sysDir = "$env:SystemRoot\System32"
    $copied = 0
    foreach ($dll in $vcDlls) {
        $src = Join-Path $sysDir $dll
        if (Test-Path -LiteralPath $src) {
            Copy-Item -LiteralPath $src -Destination (Join-Path $PhpDirectory $dll) -Force
            $copied++
        }
    }

    if ($copied -eq $vcDlls.Count) {
        Write-Host "VC++ Runtime DLLs copiadas do sistema para PHP portatil."
        return
    }

    # Last resort: download and install VC++ Redistributable
    Write-Host "[AVISO] VC++ Runtime nao encontrado no sistema. Tentando baixar e instalar..." -ForegroundColor Yellow
    $vcRedistUrl = "https://aka.ms/vs/17/release/vc_redist.x64.exe"
    $vcRedistPath = Join-Path $DownloadsDir "vc_redist.x64.exe"
    try {
        Download-File -Url $vcRedistUrl -Destination $vcRedistPath
        $proc = Start-Process -FilePath $vcRedistPath -ArgumentList @("/install", "/quiet", "/norestart") -Wait -PassThru
        if ($proc.ExitCode -eq 0 -or $proc.ExitCode -eq 3010) {
            Write-Host "VC++ Redistributable instalado com sucesso."
            # Copy newly available DLLs
            foreach ($dll in $vcDlls) {
                $src = Join-Path $sysDir $dll
                if (Test-Path -LiteralPath $src) {
                    Copy-Item -LiteralPath $src -Destination (Join-Path $PhpDirectory $dll) -Force
                }
            }
        } else {
            Write-Host "[AVISO] Instalador VC++ retornou codigo $($proc.ExitCode)." -ForegroundColor Yellow
        }
    } catch {
        Write-Host "[AVISO] Falha ao baixar/instalar VC++ Redistributable: $($_.Exception.Message)" -ForegroundColor Yellow
    }
}

function Get-PhpMissingExtensions {
    param([string]$PhpExe)

    if (-not (Test-Path -LiteralPath $PhpExe)) {
        return $RequiredPhpExtensions
    }

    try {
        $phpDir = Split-Path -Parent $PhpExe
        $phpIni = Join-Path $phpDir "php.ini"
        $env:PHPRC = $phpDir
        $env:PATH = "$phpDir;$env:PATH"
        $extensions = & $PhpExe -c $phpIni -m 2>&1
        if ($LASTEXITCODE -ne 0) {
            return $RequiredPhpExtensions
        }

        $lowerExtensions = $extensions | ForEach-Object { $_.ToString().ToLowerInvariant() }
        $missing = @()
        foreach ($extension in $RequiredPhpExtensions) {
            if ($lowerExtensions -notcontains $extension.ToLowerInvariant()) {
                $missing += $extension
            }
        }

        return $missing
    } catch {
        return $RequiredPhpExtensions
    }
}

function Test-PhpReady {
    param([string]$PhpExe)

    $missing = @(Get-PhpMissingExtensions -PhpExe $PhpExe)
    return $missing.Count -eq 0
}

function Write-PhpDiagnostics {
    param([string]$PhpExe)

    $phpDir = Split-Path -Parent $PhpExe
    $phpIni = Join-Path $phpDir "php.ini"
    $extDir = Join-Path $phpDir "ext"
    $missing = @(Get-PhpMissingExtensions -PhpExe $PhpExe)

    Write-Host "[ERRO] Extensoes PHP faltando: $($missing -join ', ')" -ForegroundColor Red
    Write-Host "[INFO] PHP exe: $PhpExe"
    Write-Host "[INFO] PHP ini: $phpIni"
    Write-Host ""

    Write-Host "[DIAG] php -v:"
    try {
        $vOut = & $PhpExe -c $phpIni -v 2>&1
        Write-Host "  Exit code: $LASTEXITCODE"
        $vOut | Select-Object -First 5 | ForEach-Object { Write-Host "  $_" }
    } catch {
        Write-Host "  EXCEPTION: $($_.Exception.Message)"
    }

    Write-Host "[DIAG] php --ini:"
    try {
        $iniOut = & $PhpExe -c $phpIni --ini 2>&1
        Write-Host "  Exit code: $LASTEXITCODE"
        $iniOut | Select-Object -First 10 | ForEach-Object { Write-Host "  $_" }
    } catch {
        Write-Host "  EXCEPTION: $($_.Exception.Message)"
    }

    Write-Host "[DIAG] php -m:"
    try {
        $mOut = & $PhpExe -c $phpIni -m 2>&1
        Write-Host "  Exit code: $LASTEXITCODE"
        Write-Host "  Line count: $($mOut.Count)"
        $mOut | Select-Object -First 60 | ForEach-Object { Write-Host "  $_" }
    } catch {
        Write-Host "  EXCEPTION: $($_.Exception.Message)"
    }

    Write-Host ""
    Write-Host "[DIAG] Extension DLLs em ext/:"
    $requiredDlls = @("php_curl.dll", "php_fileinfo.dll", "php_mbstring.dll", "php_openssl.dll", "php_pdo_sqlite.dll", "php_sqlite3.dll", "php_zip.dll")
    foreach ($dll in $requiredDlls) {
        $path = Join-Path $extDir $dll
        if (Test-Path -LiteralPath $path) {
            Write-Host "  [OK] $dll" -ForegroundColor Green
        } else {
            Write-Host "  [FALTA] $dll" -ForegroundColor Red
        }
    }

    Write-Host "[DIAG] DLLs raiz:"
    $rootDlls = @("php8.dll", "libcrypto-3-x64.dll", "libssl-3-x64.dll", "libsqlite3.dll", "vcruntime140.dll", "vcruntime140_1.dll", "msvcp140.dll")
    foreach ($dll in $rootDlls) {
        $path = Join-Path $phpDir $dll
        if (Test-Path -LiteralPath $path) {
            Write-Host "  [OK] $dll" -ForegroundColor Green
        } else {
            Write-Host "  [FALTA] $dll" -ForegroundColor Red
        }
    }

    Write-Host ""
    if ((-not (Test-Path (Join-Path $phpDir "vcruntime140.dll"))) -or (-not (Test-Path (Join-Path $phpDir "msvcp140.dll")))) {
        Write-Host "[DICA] VC++ Runtime DLLs nao encontradas na pasta do PHP." -ForegroundColor Yellow
        Write-Host "       O PHP 8.4 NTS vs17 precisa de vcruntime140.dll, vcruntime140_1.dll e msvcp140.dll." -ForegroundColor Yellow
        Write-Host "       Instale o VC++ Redistributable 2015-2022 x64 ou copie as DLLs manualmente." -ForegroundColor Yellow
    }

    if (Test-Path -LiteralPath $phpIni) {
        Write-Host "[DIAG] Conteudo do php.ini:"
        Get-Content $phpIni | ForEach-Object { Write-Host "  $_" }
    }
}

function Test-NodeReady {
    param(
        [string]$NodeExe,
        [string]$NpmCmd
    )

    if (-not (Test-Path -LiteralPath $NodeExe) -or -not (Test-Path -LiteralPath $NpmCmd)) {
        return $false
    }

    try {
        & $NodeExe --version 1>$null 2>$null
        if ($LASTEXITCODE -ne 0) {
            return $false
        }

        & $NpmCmd --version 1>$null 2>$null
        if ($LASTEXITCODE -ne 0) {
            return $false
        }

        return $true
    } catch {
        return $false
    }
}

function Test-PythonReady {
    param([string]$PythonExe)

    if (-not (Test-Path -LiteralPath $PythonExe)) {
        return $false
    }

    try {
        & $PythonExe -c "import pip; print('ok')" 1>$null 2>$null
        if ($LASTEXITCODE -ne 0) {
            return $false
        }

        return $true
    } catch {
        return $false
    }
}

function Install-ZipWithSingleRoot {
    param(
        [string]$ZipPath,
        [string]$DestinationPath
    )

    $tempDir = Join-Path $DownloadsDir ([System.IO.Path]::GetFileNameWithoutExtension($ZipPath) + "-extract")
    if (Test-Path -LiteralPath $tempDir) {
        Remove-DirectoryResilient -Path $tempDir
    }

    Expand-ZipFile -ZipPath $ZipPath -DestinationPath $tempDir

    if (Test-Path -LiteralPath $DestinationPath) {
        Remove-DirectoryResilient -Path $DestinationPath
    }
    New-Item -ItemType Directory -Path $DestinationPath -Force | Out-Null

    $children = @(Get-ChildItem -LiteralPath $tempDir -Force)
    if ($children.Count -eq 1 -and $children[0].PSIsContainer) {
        Copy-Item -Path (Join-Path $children[0].FullName "*") -Destination $DestinationPath -Recurse -Force
    } else {
        Copy-Item -Path (Join-Path $tempDir "*") -Destination $DestinationPath -Recurse -Force
    }

    Remove-DirectoryResilient -Path $tempDir
}

function Get-OfflinePipArguments {
    $wheelDirs = @($OfflinePipWheelsDir, $DownloadedPipWheelsDir)

    foreach ($wheelDir in $wheelDirs) {
        if (-not (Test-Path -LiteralPath $wheelDir)) {
            continue
        }

        $pipWheel = Get-ChildItem -LiteralPath $wheelDir -Filter "pip-*-py3-none-any.whl" -File -ErrorAction SilentlyContinue |
            Sort-Object Name -Descending |
            Select-Object -First 1

        if ($pipWheel) {
            Write-Host "Instalando pip usando wheel offline: $($pipWheel.Name)"
            return @("--no-index", "--find-links", $wheelDir)
        }
    }

    return @()
}

function Install-Python {
    param(
        [string]$ZipPath,
        [string]$DestinationPath,
        [string]$GetPipPath
    )

    if (Test-Path -LiteralPath $DestinationPath) {
        Remove-DirectoryResilient -Path $DestinationPath
    }
    New-Item -ItemType Directory -Path $DestinationPath -Force | Out-Null

    Write-Host "Extraindo Python portatil em $DestinationPath"
    Expand-ZipFile -ZipPath $ZipPath -DestinationPath $DestinationPath

    # Enable import site and site-packages in the ._pth file
    $pthFiles = Get-ChildItem -LiteralPath $DestinationPath -Filter "python*._pth" -File
    foreach ($pthFile in $pthFiles) {
        $lines = Get-Content -LiteralPath $pthFile.FullName
        $newLines = foreach ($line in $lines) {
            if ($line -match '^\s*#\s*import\s+site') {
                'import site'
            } else {
                $line
            }
        }
        # Ensure Lib\site-packages is included for pip
        if ($newLines -notcontains 'Lib\site-packages') {
            $newLines += 'Lib\site-packages'
        }
        Set-Content -LiteralPath $pthFile.FullName -Value $newLines -Encoding ASCII
    }

    # Create Lib\site-packages directory
    $sitePackages = Join-Path $DestinationPath "Lib\site-packages"
    New-Item -ItemType Directory -Path $sitePackages -Force | Out-Null

    # Bootstrap pip using get-pip.py
    $pythonExe = Join-Path $DestinationPath "python.exe"
    Write-Host "Instalando pip via get-pip.py..."
    $getPipArgs = @($GetPipPath, "--no-warn-script-location", "--no-cache-dir") + @(Get-OfflinePipArguments)
    # get-pip.py escreve avisos em stderr; usar Continue para nao tratar como erro fatal
    $prevEAP = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    & $pythonExe @getPipArgs 2>&1 | ForEach-Object { Write-Host "  $_" }
    $pipExit = $LASTEXITCODE
    $ErrorActionPreference = $prevEAP
    if ($pipExit -ne 0) {
        throw "get-pip.py falhou com codigo $pipExit."
    }
}

function Install-PythonFromInstaller {
    param(
        [string]$InstallerPath,
        [string]$DestinationPath
    )

    if (Test-Path -LiteralPath $DestinationPath) {
        Remove-DirectoryResilient -Path $DestinationPath
    }
    New-Item -ItemType Directory -Path $DestinationPath -Force | Out-Null

    $logPath = Join-Path $DownloadsDir "python-install.log"
    Write-Host "Instalando Python portatil em $DestinationPath"
    $arguments = "/quiet InstallAllUsers=0 TargetDir=`"$DestinationPath`" Include_launcher=0 Include_pip=1 Include_tcltk=0 Include_test=0 Include_doc=0 Include_symbols=0 Include_debug=0 PrependPath=0 Shortcuts=0 /log `"$logPath`""
    $proc = Start-Process -FilePath $InstallerPath -ArgumentList $arguments -Wait -PassThru -WindowStyle Hidden

    if ($proc.ExitCode -ne 0) {
        throw "Instalador do Python falhou com codigo $($proc.ExitCode). Log: $logPath"
    }

    $pythonExe = Join-Path $DestinationPath "python.exe"
    if (-not (Test-Path -LiteralPath $pythonExe)) {
        throw "Instalador do Python terminou, mas python.exe nao apareceu em $DestinationPath."
    }

    $prevEAP = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    & $pythonExe -m pip --version 1>$null 2>$null
    $pipExit = $LASTEXITCODE
    $ErrorActionPreference = $prevEAP
    if ($pipExit -ne 0) {
        throw "Python foi instalado, mas pip nao respondeu corretamente."
    }
}

function Test-ComposerHash {
    param(
        [string]$PharPath,
        [string]$ShaPath
    )

    $expected = (Get-Content -LiteralPath $ShaPath -Raw).Trim().Split(" ")[0].Trim()
    $actual = (Get-FileHash -LiteralPath $PharPath -Algorithm SHA256).Hash.ToLowerInvariant()
    if ($actual -ne $expected.ToLowerInvariant()) {
        throw "Hash do composer.phar nao bate. Esperado $expected, obtido $actual."
    }
}

New-Item -ItemType Directory -Path $DownloadsDir -Force | Out-Null
New-Item -ItemType Directory -Path $ComposerDir -Force | Out-Null

Write-VxBanner "Baixar/Preparar Ferramentas"

# Se o cache compacto existir e o .build tiver sido removido, restaura apenas
# o runtime funcional antes de decidir quais downloads ainda sao necessarios.
# O -Force continua significando reinstalacao limpa e ignora o bundle.
if ($usingDefaultToolsDir -and -not $Force -and (Get-Command Restore-VulnixBuildRuntimeBundle -ErrorAction SilentlyContinue)) {
    $runtimeRestore = Restore-VulnixBuildRuntimeBundle `
        -ProjectRoot $RootDir.ProviderPath `
        -IfMissing `
        -Quiet
    if ($runtimeRestore.Restored) {
        Write-VxOk "Runtime compacto restaurado" ".build"
    }
}

$PhpExe = Join-Path $PhpDir "php.exe"
$NodeExe = Join-Path $NodeDir "node.exe"
$NpmCmd = Join-Path $NodeDir "npm.cmd"
$PythonExe = Join-Path $PythonDir "python.exe"

Write-VxSection "INSTALANDO FERRAMENTAS"

Clear-StaleSiblingDirectories -ParentDirectory $ToolsFull -BaseName "python"
Clear-StaleSiblingDirectories -ParentDirectory $ToolsFull -BaseName "node"
Clear-StaleSiblingDirectories -ParentDirectory $ToolsFull -BaseName "php"

# ── Determina quais ferramentas precisam de download ──────────────────────────
$phpReady = $false
if (-not $Force -and (Test-Path -LiteralPath $PhpExe)) {
    try {
        Configure-PhpIni -PhpDirectory $PhpDir
        $phpReady = Test-PhpReady -PhpExe $PhpExe
    } catch {
        Write-VxWarn "Nao consegui reconfigurar PHP existente: $($_.Exception.Message)"
    }
}
$needPhp     = $Force -or -not $phpReady
$needNode    = $Force -or -not (Test-NodeReady -NodeExe $NodeExe -NpmCmd $NpmCmd)
$needPython  = $Force -or -not (Test-PythonReady -PythonExe $PythonExe)
$needComposer = $Force -or -not (Test-Path -LiteralPath $ComposerPhar)

# ── Downloads paralelos — PHP, Node, Python e Composer ao mesmo tempo ─────────
# Cada job baixa apenas se o zip nao estiver em cache local nem offline.
$downloadJobs = @()

function Start-DownloadJob {
    param(
        [string]$Label,
        [string]$Url,
        [string]$Dest,
        [string]$OfflineName,
        [string]$OfflineDir,
        [string]$ExpectedSha256 = ""
    )
    $job = Start-Job -ScriptBlock {
        param($Url, $Dest, $OfflineName, $OfflineDir, $ExpectedSha256)
        $offlinePath = Join-Path $OfflineDir $OfflineName
        if (Test-Path -LiteralPath $offlinePath) {
            $dir = Split-Path -Parent $Dest
            if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
            Copy-Item -LiteralPath $offlinePath -Destination $Dest -Force
            return "offline:$offlinePath"
        }
        if (Test-Path -LiteralPath $Dest) {
            if ($ExpectedSha256) {
                try {
                    $cachedSha256 = (Get-FileHash -LiteralPath $Dest -Algorithm SHA256).Hash.ToLowerInvariant()
                    if ($cachedSha256 -eq $ExpectedSha256.ToLowerInvariant()) {
                        $sizeMB = [math]::Round((Get-Item $Dest).Length / 1MB, 1)
                        return "cache:$Dest (${sizeMB} MB)"
                    }
                } catch { }
                Remove-Item -LiteralPath $Dest -Force -ErrorAction SilentlyContinue
            } else {
                $sizeMB = [math]::Round((Get-Item $Dest).Length / 1MB, 1)
                return "cache:$Dest (${sizeMB} MB)"
            }
        }
        $dir = Split-Path -Parent $Dest
        if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
        $attempt = 0
        while ($attempt -lt 3) {
            $attempt++
            try {
                Invoke-WebRequest -Uri $Url -OutFile $Dest -UseBasicParsing -TimeoutSec 300
                if ($ExpectedSha256) {
                    $actualSha256 = (Get-FileHash -LiteralPath $Dest -Algorithm SHA256).Hash.ToLowerInvariant()
                    if ($actualSha256 -ne $ExpectedSha256.ToLowerInvariant()) {
                        Remove-Item -LiteralPath $Dest -Force -ErrorAction SilentlyContinue
                        throw "SHA-256 do PHP nao bate. Esperado $ExpectedSha256, obtido $actualSha256."
                    }
                }
                return "ok:$Dest"
            } catch {
                if ($attempt -ge 3) { throw "Falha ao baixar $Url apos 3 tentativas: $($_.Exception.Message)" }
                Start-Sleep -Seconds ([math]::Pow(2, $attempt))
            }
        }
    } -ArgumentList $Url, $Dest, $OfflineName, $OfflineDir, $ExpectedSha256
    return @{ Label = $Label; Job = $job }
}

if ($needPhp) {
    $phpRelease = Resolve-PhpRelease `
        -OverrideUrl $PhpUrl `
        -ManifestUrl $PhpManifestUrl `
        -PreferredBranch $PhpBranch `
        -OfflineDirectory $OfflineDir
    $PhpUrl = $phpRelease.Url
    $PhpOfflineName = $phpRelease.OfflineName
    $PhpExpectedSha256 = $phpRelease.Sha256
    Write-VxInfo "PHP selecionado: $($phpRelease.Version)"
}

if ($needPhp) {
    $downloadJobs += Start-DownloadJob "PHP" $PhpUrl $PhpZip $PhpOfflineName $OfflineDir $PhpExpectedSha256
}
if ($needNode) {
    $downloadJobs += Start-DownloadJob "Node" $NodeUrl $NodeZip "node-v24.15.0-win-x64.zip" $OfflineDir
}
if ($needPython) {
    $downloadJobs += Start-DownloadJob "Python embed" $PythonUrl $PythonZip "python-3.12.10-embed-amd64.zip" $OfflineDir
    $downloadJobs += Start-DownloadJob "get-pip.py" $GetPipUrl $GetPipScript "get-pip.py" $OfflineDir
}
if ($needComposer) {
    $downloadJobs += Start-DownloadJob "Composer" $ComposerUrl $ComposerPhar "composer.phar" $OfflineDir
    $downloadJobs += Start-DownloadJob "Composer SHA" $ComposerShaUrl $ComposerShaPath "composer.phar.sha256" $OfflineDir
}

if ($downloadJobs.Count -gt 0) {
    $labels = ($downloadJobs | ForEach-Object { $_.Label }) -join ", "
    Write-VxStep "Baixando em paralelo: $labels..."
    $downloadJobs | ForEach-Object {
        $result = Receive-Job -Job $_.Job -Wait -ErrorAction Stop
        $status = if ($result -match "^(offline|cache):") { "cache" } else { "baixado" }
        Write-VxOk "$($_.Label) $status"
        Remove-Job -Job $_.Job
    }
} else {
    Write-VxOk "Todos os downloads ja estao em cache"
}

# ── Extração e instalação (sequencial — cada etapa depende da anterior) ────────
if ($needPhp) {
    if (Test-Path -LiteralPath $PhpDir) { Remove-DirectoryResilient -Path $PhpDir }
    Expand-ZipFile -ZipPath $PhpZip -DestinationPath $PhpDir
    Ensure-VcRedist -PhpDirectory $PhpDir
    Configure-PhpIni -PhpDirectory $PhpDir
    if (-not (Test-PhpReady -PhpExe $PhpExe)) {
        Write-PhpDiagnostics -PhpExe $PhpExe
        throw "PHP portatil foi baixado, mas ainda esta sem extensoes obrigatorias."
    }
    Write-VxOk "PHP portatil instalado"
} else {
    Write-VxOk "PHP portatil ja existe"
}

if ($needNode) {
    Install-ZipWithSingleRoot -ZipPath $NodeZip -DestinationPath $NodeDir
    if (-not (Test-NodeReady -NodeExe $NodeExe -NpmCmd $NpmCmd)) {
        throw "Node/npm portatil foi baixado, mas falhou ao executar."
    }
    Write-VxOk "Node/npm portatil instalado"
} else {
    Write-VxOk "Node/npm portatil ja existe"
}

if ($needPython) {
    $offlinePythonInstaller = Join-Path $OfflineDir "python-3.12.10-amd64.exe"
    if (Test-Path -LiteralPath $offlinePythonInstaller) {
        Get-ToolFile -Url $PythonInstallerUrl -Destination $PythonInstaller -OfflineName "python-3.12.10-amd64.exe"
        Install-PythonFromInstaller -InstallerPath $PythonInstaller -DestinationPath $PythonDir
    } else {
        Install-Python -ZipPath $PythonZip -DestinationPath $PythonDir -GetPipPath $GetPipScript
    }
    if (-not (Test-PythonReady -PythonExe $PythonExe)) {
        throw "Python portatil foi instalado, mas pip nao foi configurado corretamente."
    }
    Write-VxOk "Python portatil instalado"
} else {
    Write-VxOk "Python portatil ja existe"
}

if ($needComposer) {
    Test-ComposerHash -PharPath $ComposerPhar -ShaPath $ComposerShaPath
    Write-VxOk "Composer instalado e verificado"
} else {
    Write-VxOk "Composer ja existe"
}

$composerBatContent = @'
@echo off
setlocal
set "PHP=%~dp0..\php\php.exe"
set "PHPINI=%~dp0..\php\php.ini"
set "PHPRC=%~dp0..\php"
set "PATH=%~dp0..\php;%PATH%"
"%PHP%" -c "%PHPINI%" "%~dp0composer.phar" %*
set "EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %EXIT_CODE%
'@
Set-Content -LiteralPath $ComposerBat -Value $composerBatContent -Encoding ASCII

$env:PHPRC = $PhpDir
$env:PATH  = "$PhpDir;$env:PATH"
$prevEAP   = $ErrorActionPreference
$ErrorActionPreference = "Continue"
$phpVersion      = & $PhpExe    -c (Join-Path $PhpDir "php.ini") -v 2>&1 | Select-Object -First 1
$nodeVersion     = & $NodeExe   --version 2>&1 | Select-Object -First 1
$npmVersion      = & $NpmCmd    --version 2>&1 | Select-Object -First 1
$pythonVersion   = & $PythonExe --version 2>&1 | Select-Object -First 1
$composerVersion = & $ComposerBat --version --no-ansi 2>&1 | Select-Object -First 1
$ErrorActionPreference = $prevEAP

Write-VxSection "FERRAMENTAS PRONTAS"
Write-VxOk "PHP"      "$phpVersion"
Write-VxOk "Node"     "$nodeVersion"
Write-VxOk "npm"      "$npmVersion"
Write-VxOk "Python"   "$pythonVersion"
Write-VxOk "Composer" "$composerVersion"

# ── Instalar dependencias Python do Backend ───────────────────────────────────
Write-VxSection "DEPENDENCIAS PYTHON (Backend)"

$BackendDir  = Join-Path $RootDir "backend"
$RequirementsFile = Join-Path $BackendDir "requirements.txt"

if (-not (Test-Path -LiteralPath $RequirementsFile)) {
    Write-VxWarn "backend\requirements.txt nao encontrado. Pulando pip install."
} else {
    # setuptools e wheel sao necessarios para compilar pacotes com pyproject.toml
    # O Python embedded nao os inclui por padrao — instalar antes do requirements.txt
    Write-VxStep "Instalando setuptools e wheel..."
    $prevEAP = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    & $PythonExe -m pip install --upgrade setuptools wheel --no-warn-script-location 2>&1 |
        ForEach-Object { Write-Host "  $_" }
    $setupExit = $LASTEXITCODE
    $ErrorActionPreference = $prevEAP
    if ($setupExit -ne 0) {
        throw "Instalacao de setuptools falhou com codigo $setupExit."
    }
    Write-VxOk "setuptools e wheel instalados"

    Write-VxStep "pip install -r backend\requirements.txt ..."
    $prevEAP = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    & $PythonExe -m pip install -r $RequirementsFile --no-warn-script-location 2>&1 |
        ForEach-Object { Write-Host "  $_" }
    $pipExit = $LASTEXITCODE
    $ErrorActionPreference = $prevEAP
    if ($pipExit -ne 0) {
        throw "pip install falhou com codigo $pipExit."
    }
    Write-VxOk "Dependencias Python instaladas"
}

# ── Preparar Laravel apos clone limpo ──────────────────────────────────────
Write-VxSection "DEPENDENCIAS LARAVEL"

$LaravelDir = Join-Path $RootDir "frontend"
$EnsureLaravelEnvScript = Join-Path $RootDir "scripts\ensure-laravel-env.bat"
$LaravelVendorAutoload = Join-Path $LaravelDir "vendor\autoload.php"
$LaravelNodeModules = Join-Path $LaravelDir "node_modules\.bin\vite.cmd"
$LaravelPackageJson = Join-Path $LaravelDir "package.json"
$LaravelArtisan = Join-Path $LaravelDir "artisan"
$PhpIni = Join-Path $PhpDir "php.ini"

if (-not (Test-Path -LiteralPath $LaravelDir)) {
    Write-VxWarn "frontend nao encontrado. Pulando preparo do Laravel."
} else {
    Write-VxStep "Preparando .env, pastas runtime e permissoes..."
    Invoke-Checked `
        -FilePath $EnsureLaravelEnvScript `
        -Arguments @() `
        -ErrorMessage "Falha ao preparar .env do Laravel."
    Write-VxOk ".env e storage do Laravel OK"

    if (-not (Test-Path -LiteralPath $LaravelVendorAutoload)) {
        Write-VxStep "Instalando dependencias PHP do Laravel..."
        Invoke-Checked `
            -FilePath $PhpExe `
            -Arguments @("-c", $PhpIni, $ComposerPhar, "install", "--no-dev", "--optimize-autoloader", "--prefer-dist", "--no-interaction") `
            -WorkingDirectory $LaravelDir `
            -ErrorMessage "Falha ao instalar dependencias PHP do Laravel."
        Write-VxOk "vendor/ instalado"
    } else {
        Write-VxOk "vendor/ ja existe"
    }

    Write-VxStep "Garantindo APP_KEY..."
    Invoke-Checked `
        -FilePath $EnsureLaravelEnvScript `
        -Arguments @() `
        -ErrorMessage "Falha ao gerar APP_KEY do Laravel."
    Write-VxOk "APP_KEY OK"

    if (Test-Path -LiteralPath $LaravelArtisan) {
        Write-VxStep "Rodando migrations..."
        Invoke-Checked `
            -FilePath $PhpExe `
            -Arguments @("-c", $PhpIni, "artisan", "migrate", "--force", "--no-interaction") `
            -WorkingDirectory $LaravelDir `
            -ErrorMessage "Falha ao rodar migrations do Laravel."
        Write-VxOk "Banco SQLite preparado"
    }

    if ((Test-Path -LiteralPath $LaravelPackageJson) -and -not (Test-Path -LiteralPath $LaravelNodeModules)) {
        Write-VxStep "Instalando dependencias frontend do Laravel..."
        Invoke-Checked `
            -FilePath $NpmCmd `
            -Arguments @("install") `
            -WorkingDirectory $LaravelDir `
            -ErrorMessage "Falha ao instalar dependencias frontend do Laravel."
        Write-VxOk "node_modules do Laravel instalado"
    } elseif (Test-Path -LiteralPath $LaravelPackageJson) {
        Write-VxOk "node_modules do Laravel ja existe"
    }
}

# Glow e um componente opcional do leitor de documentacao no terminal. Ele
# usa o mesmo cache/offline directory das demais ferramentas e nunca bloqueia
# o build principal quando a rede estiver indisponivel.
$EnsureGlowScript = Join-Path $PSScriptRoot "Ensure-Glow.ps1"
if (Test-Path -LiteralPath $EnsureGlowScript) {
    Write-VxSection "DOCUMENTACAO NO TERMINAL"
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $EnsureGlowScript -Optional
    if ($LASTEXITCODE -ne 0) {
        Write-VxWarn "Glow nao foi preparado; a documentacao continuara disponivel pelo fallback de texto."
    }
}

Write-VxDone "Ambiente pronto. Rode .\vulnix.bat -> [3] para dev ou [4] para build."
