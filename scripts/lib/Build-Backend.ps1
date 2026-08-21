# Documentação leiga: documentacao-leiga/build/01_SCRIPTS_POWERSHELL.md
[CmdletBinding()]
param(
    [string]$Python = "python",
    [string]$OutputDir = ""
)

$ErrorActionPreference = "Stop"
$RootDir = Resolve-Path (Join-Path $PSScriptRoot "..\..")
$BackendDir = Join-Path $RootDir "Backend"
$BuildDir = Join-Path $RootDir ".build\backend"
$LogsDir = Join-Path $RootDir ".build\logs"

if (-not $OutputDir) {
    $OutputDir = Join-Path $RootDir "dist\backend"
}

New-Item -ItemType Directory -Path $BuildDir -Force | Out-Null
New-Item -ItemType Directory -Path $OutputDir -Force | Out-Null
New-Item -ItemType Directory -Path $LogsDir -Force | Out-Null

$timestamp = Get-Date -Format "yyyyMMdd-HHmmss"
$logFile = Join-Path $LogsDir "build-backend-$timestamp.log"

Write-Host "[BUILD] Log sendo salvo em: $logFile"

# ── Funcao auxiliar: roda comando externo, captura stderr sem travar ──────────
# PowerShell 5 com $ErrorActionPreference=Stop lanca NativeCommandError para
# cada linha que o programa externo escreve em stderr (INFO, WARNING, etc.).
# Solucao: usar Continue localmente e checar $LASTEXITCODE apos o comando.
function Invoke-External {
    param(
        [string]$Description,
        [scriptblock]$Command
    )
    Write-Host "[RUN] $Description"
    $prevEAP = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    try {
        & $Command 2>&1 | Tee-Object -FilePath $logFile -Append
    } finally {
        $ErrorActionPreference = $prevEAP
    }
    if ($LASTEXITCODE -ne 0) {
        throw "$Description falhou com codigo $LASTEXITCODE. Verifique o log: $logFile"
    }
}

function Copy-DirectoryFiltered {
    param(
        [string]$Source,
        [string]$Destination,
        [string[]]$ExcludeFiles = @(),
        [string[]]$ExcludeDirs = @()
    )

    if (-not (Test-Path -LiteralPath $Source)) {
        throw "Diretorio de ferramenta nao encontrado: $Source"
    }

    if (Test-Path -LiteralPath $Destination) {
        Remove-Item -LiteralPath $Destination -Recurse -Force
    }
    New-Item -ItemType Directory -Path $Destination -Force | Out-Null

    $sourceFull = [System.IO.Path]::GetFullPath($Source).TrimEnd('\')
    Get-ChildItem -LiteralPath $sourceFull -Recurse -Force | ForEach-Object {
        $relative = $_.FullName.Substring($sourceFull.Length).TrimStart('\')
        $parts = $relative -split '[\\/]'

        if ($_.PSIsContainer) {
            if ($ExcludeDirs -contains $_.Name) {
                return
            }
            New-Item -ItemType Directory -Path (Join-Path $Destination $relative) -Force | Out-Null
            return
        }

        if ($ExcludeFiles -contains $_.Name) {
            return
        }
        if ($parts | Where-Object { $ExcludeDirs -contains $_ }) {
            return
        }

        $target = Join-Path $Destination $relative
        New-Item -ItemType Directory -Path (Split-Path -Parent $target) -Force | Out-Null
        Copy-Item -LiteralPath $_.FullName -Destination $target -Force
    }
}

function Get-PEMachineName {
    param([string]$Path)

    if (-not (Test-Path -LiteralPath $Path)) {
        return "missing"
    }

    $fs = [System.IO.File]::OpenRead((Resolve-Path $Path))
    try {
        $reader = New-Object System.IO.BinaryReader($fs)
        $fs.Seek(0x3c, [System.IO.SeekOrigin]::Begin) | Out-Null
        $peOffset = $reader.ReadInt32()
        $fs.Seek($peOffset + 4, [System.IO.SeekOrigin]::Begin) | Out-Null
        $machine = $reader.ReadUInt16()
        switch ($machine) {
            0x014c { "x86" }
            0x8664 { "x64" }
            0xaa64 { "arm64" }
            default { "0x{0:X4}" -f $machine }
        }
    } finally {
        $fs.Dispose()
    }
}

function Copy-X86VcRuntime {
    param([string]$Destination)

    $requiredDlls = @("msvcp140.dll", "vcruntime140.dll")
    $optionalDlls = @("vcruntime140_1.dll")
    $sourceDirs = @(
        # Fonte principal: Backend/Tools_bin/nmap já tem vcruntime140 + msvcp140 x86
        (Join-Path $RootDir "Backend\Tools_bin\nmap"),
        (Join-Path $RootDir "scripts\offline\vcredist\x86"),
        (Join-Path $RootDir "scripts\offline\vcredist-x86"),
        "$env:SystemRoot\SysWOW64"
    )

    New-Item -ItemType Directory -Path $Destination -Force | Out-Null

    foreach ($dll in ($requiredDlls + $optionalDlls)) {
        $source = $null
        foreach ($sourceDir in $sourceDirs) {
            $candidate = Join-Path $sourceDir $dll
            if ((Test-Path -LiteralPath $candidate) -and (Get-PEMachineName -Path $candidate) -eq "x86") {
                $source = $candidate
                break
            }
        }

        if ($source) {
            Copy-Item -LiteralPath $source -Destination (Join-Path $Destination $dll) -Force
            Write-Host "[OK] VC++ x86 runtime copiado para Nmap: $dll"
        } elseif ($requiredDlls -contains $dll) {
            throw "DLL VC++ x86 obrigatoria nao encontrada para o Nmap: $dll. Rode scripts\export-offline-tools.bat em um PC com VC++ Redistributable x86 instalado, ou instale o VC++ Redistributable 2015-2022 x86 no PC de build."
        }
    }
}

# ── Instalar dependencias no Python portatil ──────────────────────────────────
Invoke-External "pip upgrade" {
    & $Python -m pip install --upgrade pip --no-warn-script-location
}
Invoke-External "pip install setuptools/wheel" {
    & $Python -m pip install setuptools wheel --no-warn-script-location
}
Invoke-External "pip install requirements + pyinstaller" {
    & $Python -m pip install -r (Join-Path $BackendDir "requirements.txt") pyinstaller --no-warn-script-location
}

# ── PyInstaller: gerar pasta onedir do backend ────────────────────────────────
Push-Location $RootDir
try {
    Invoke-External "PyInstaller build" {
        & $Python -m PyInstaller `
            --clean `
            --noconfirm `
            --log-level WARN `
            --distpath $OutputDir `
            --workpath (Join-Path $BuildDir "pyinstaller") `
            (Join-Path $PSScriptRoot "vulnix-api.spec")
    }

    # O scanner de código foi consolidado em app/scanners.py nesta versão.
    # O caminho antigo app/services/sast/vulnix_ai_scanner.py não existe mais
    # e fazia o pacote portátil falhar depois de gerar o backend principal.
    Invoke-External "PyInstaller SAST build" {
        & $Python -m PyInstaller `
            --clean `
            --noconfirm `
            --log-level WARN `
            --onefile `
            --name "vulnix-sast" `
            --distpath (Join-Path $OutputDir "vulnix-api") `
            --workpath (Join-Path $BuildDir "pyinstaller-sast") `
            --specpath $BuildDir `
            --paths $BackendDir `
            (Join-Path $BackendDir "app\scanners.py")
    }
} finally {
    Pop-Location
}

# ── Verificar artefato gerado (onedir: pasta vulnix-api/ com exe dentro) ──────
$expectedExe = Join-Path $OutputDir "vulnix-api\vulnix-api.exe"
if (-not (Test-Path -LiteralPath $expectedExe)) {
    throw "[ERRO] PyInstaller nao gerou: $expectedExe`n       Verifique o log em: $logFile"
}

$expectedSastExe = Join-Path $OutputDir "vulnix-api\vulnix-sast.exe"
if (-not (Test-Path -LiteralPath $expectedSastExe)) {
    throw "[ERRO] Backend nao gerou o motor interno de analise: $expectedSastExe`n       Verifique o log em: $logFile"
}

$backendOutDir = Split-Path -Parent $expectedExe
$internalToolsDir = Join-Path $backendOutDir "_internal\Tools_bin"
if (Test-Path -LiteralPath $internalToolsDir) {
    Remove-Item -LiteralPath $internalToolsDir -Recurse -Force
}

$nmapExcludeFiles = @(
    # Ferramentas standalone nao usadas
    "ncat.exe", "nping.exe",
    # GUI / instalador / atalho
    "Uninstall.exe", "Zenmap.lnk",
    # ndiff (comparador de scans) — nao usado
    "ndiff.bat", "ndiff.py",
    # Bancos de dados nao usados pelos perfis de scan
    "nmap-os-db",        # requer -O (OS detection) — nenhum perfil usa
    "nmap-mac-prefixes", # lookup de fabricante MAC — nao usado
    # Documentacao / licencas / extras
    "CHANGELOG", "COPYING_HIGWIDGETS", "ZENMAP_README", "NDIFF_README",
    "README-WIN32", "3rd-party-licenses.txt",
    "nmap_performance.reg", "nmap.xsl", "icon1.ico",
    # DLLs do Npcap — instaladas pelo usuario em SysWOW64\Npcap\
    "wpcap.dll", "Packet.dll"
)
$nmapExcludeDirs = @("zenmap", "licenses")

Copy-DirectoryFiltered `
    -Source (Join-Path $BackendDir "Tools_bin\nmap") `
    -Destination (Join-Path $backendOutDir "Tools_bin\nmap") `
    -ExcludeFiles $nmapExcludeFiles `
    -ExcludeDirs $nmapExcludeDirs

Copy-X86VcRuntime -Destination (Join-Path $backendOutDir "Tools_bin\nmap")

New-Item -ItemType Directory -Path (Join-Path $backendOutDir "Tools_bin\subfinder") -Force | Out-Null
Copy-Item `
    -LiteralPath (Join-Path $BackendDir "Tools_bin\subfinder\subfinder.exe") `
    -Destination (Join-Path $backendOutDir "Tools_bin\subfinder\subfinder.exe") `
    -Force

$portableTools = @(
    @{
        Name = "nuclei"
        Sources = @((Join-Path $BackendDir "Tools_bin\nuclei"))
        RequiredFile = "nuclei.exe"
    },
    @{
        Name = "burp"
        Sources = @((Join-Path $BackendDir "Tools_bin\burp"))
        RequiredFile = "BurpSuiteAPI.exe"
    }
)

foreach ($tool in $portableTools) {
    $toolName = $tool.Name
    $sourceDir = $tool.Sources | Where-Object { $_ -and (Test-Path -LiteralPath $_) } | Select-Object -First 1
    if ($sourceDir) {
        Copy-DirectoryFiltered `
            -Source $sourceDir `
            -Destination (Join-Path $backendOutDir "Tools_bin\$toolName") `
            -ExcludeFiles @() `
            -ExcludeDirs @()
        Write-Host "[OK] Copiado Tools_bin\$toolName de $sourceDir"
    } else {
        throw "Motor obrigatorio ausente: Tools_bin\$toolName\$($tool.RequiredFile). O pacote nao pode ser gerado incompleto."
    }
}

Write-Host "[OK] Backend gerado em: $OutputDir\vulnix-api\"
Write-Host "[OK] Ferramentas externas copiadas para: $backendOutDir\Tools_bin\"

$assistantEnvSource = Join-Path $BackendDir "assistant.env"
if (Test-Path -LiteralPath $assistantEnvSource) {
    Copy-Item -LiteralPath $assistantEnvSource -Destination (Join-Path $backendOutDir "assistant.env") -Force
    Write-Host "[OK] assistant.env copiado para o pacote backend."
}

Write-Host "[OK] Log salvo em: $logFile"
