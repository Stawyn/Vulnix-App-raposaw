# Documentação leiga: documentacao-leiga/build/02_NSIS_INSTALLER.md
# packaging/windows/Build-NsisInstaller.ps1
# Gera o instalador NSIS padrao do Windows a partir do win-unpacked existente.
# Usa electron-builder com --prepackaged (rapido: skip do prepack).
#
# Pre-requisito: frontend\nativephp\electron\dist\win-unpacked\vulnix.exe
# precisa existir (opcao 4 do menu).

param(
    [string]$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path,
    [string]$OutDir      = ""
)

$ErrorActionPreference = "Stop"
$ProjectRoot = [System.IO.Path]::GetFullPath($ProjectRoot.Trim('"'))

if (-not $OutDir) {
    $OutDir = Join-Path $ProjectRoot "dist\windows"
}
if (-not (Test-Path $OutDir)) { New-Item -ItemType Directory -Path $OutDir | Out-Null }

$VulnixApp        = Join-Path $ProjectRoot "frontend"
$ElectronDir      = Join-Path $VulnixApp "vendor\nativephp\desktop\resources\electron"
$ElectronDist     = Join-Path $VulnixApp "nativephp\electron\dist"
$WinUnpacked      = Join-Path $ElectronDist "win-unpacked"
$ElectronBuilder  = Join-Path $ElectronDir "node_modules\.bin\electron-builder.cmd"
$VulnixIco        = Join-Path $ProjectRoot "tools\terminal\vulnix.ico"
$VulnixLogoPng    = Join-Path $ProjectRoot "installer\assets\logo.png"
$CustomNsh        = Join-Path $ProjectRoot "packaging\windows\installer.nsh"
$BuildRes         = Join-Path $ElectronDir "build"

Write-Host ""
Write-Host "  Vulnix NSIS Installer Builder" -ForegroundColor Cyan
Write-Host "  -----------------------------------------------"

# ── 1. Verificacoes ───────────────────────────────────────────────────────────
if (-not (Test-Path (Join-Path $WinUnpacked "vulnix.exe"))) {
    Write-Host ""
    Write-Host "  [ERRO] App nao encontrado em:" -ForegroundColor Red
    Write-Host "  $WinUnpacked\vulnix.exe" -ForegroundColor DarkGray
    Write-Host ""
    Write-Host "  Execute a opcao [4] (Gerar pacote portatil) primeiro." -ForegroundColor Yellow
    exit 1
}

if (-not (Test-Path $ElectronBuilder)) {
    Write-Host "  [ERRO] electron-builder nao encontrado em:" -ForegroundColor Red
    Write-Host "  $ElectronBuilder" -ForegroundColor DarkGray
    exit 1
}

# ── 2. Env vars que o electron-builder.mjs espera ─────────────────────────────
$env:APP_URL                   = "http://127.0.0.1:8000"
$env:APP_PATH                  = $VulnixApp
$env:NATIVEPHP_APP_ID          = "com.vulnix.app"
$env:NATIVEPHP_APP_NAME        = "Vulnix"
$env:NATIVEPHP_APP_FILENAME    = "vulnix"
$env:NATIVEPHP_APP_VERSION     = "1.0.0"
$env:NATIVEPHP_APP_AUTHOR      = "Vulnix"
$env:NATIVEPHP_APP_COPYRIGHT   = "Copyright (c) 2026 Vulnix"
$env:NATIVEPHP_BUILDING        = "true"
$env:NATIVEPHP_WINDOWS_TARGET  = "nsis"
$env:NATIVEPHP_WINDOWS_SIGN    = "false"
$env:NATIVEPHP_DEEPLINK_SCHEME = "vulnix"
$env:NATIVEPHP_BUILD_PATH      = Join-Path $VulnixApp "extras\backend"

# Garante node/php no PATH (electron-builder pode precisar)
$BuildTools = Join-Path $ProjectRoot ".build\tools"
$env:PATH = "$BuildTools\node;$BuildTools\php;$BuildTools\composer;$env:PATH"

# Limpa artefatos antigos
Get-ChildItem -Path $ElectronDist -Filter "*.exe" -ErrorAction SilentlyContinue | Remove-Item -Force
Get-ChildItem -Path $ElectronDist -Filter "*.blockmap" -ErrorAction SilentlyContinue | Remove-Item -Force

# ── Customizacao visual: copia icone e logo para build/ do electron-builder ──
# Convencoes do electron-builder:
#   build/installerIcon.ico   - icone do .exe do instalador
#   build/uninstallerIcon.ico - icone do uninstaller
#   build/icon.png            - icone usado pelo Electron em runtime (1024x1024)
if (-not (Test-Path $BuildRes)) { New-Item -ItemType Directory -Path $BuildRes | Out-Null }

if (Test-Path $VulnixIco) {
    Copy-Item $VulnixIco (Join-Path $BuildRes "installerIcon.ico")   -Force
    Copy-Item $VulnixIco (Join-Path $BuildRes "uninstallerIcon.ico") -Force
    Write-Host "  [icone] vulnix.ico copiado para build/installerIcon.ico" -ForegroundColor DarkGray
}
if (Test-Path $VulnixLogoPng) {
    Copy-Item $VulnixLogoPng (Join-Path $BuildRes "icon.png") -Force
    Write-Host "  [icone] logo.png copiado para build/icon.png" -ForegroundColor DarkGray
}

# ── Patch do vulnix.exe: troca icone + metadados ──────────────────────────────
# O win-unpacked\vulnix.exe foi gerado com icone padrao do Electron e metadados
# genericos. Usamos rcedit pra trocar sem refazer o build pesado.
$rceditCandidates = @(
    (Get-ChildItem -Path "$env:LOCALAPPDATA\electron-builder\Cache\winCodeSign" -Filter "rcedit-x64.exe" -Recurse -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTime -Descending | Select-Object -First 1).FullName
)
$rcedit = $rceditCandidates | Where-Object { $_ -and (Test-Path $_) } | Select-Object -First 1
$vulnixExe = Join-Path $WinUnpacked "vulnix.exe"

if ($rcedit -and (Test-Path $vulnixExe) -and (Test-Path $VulnixIco)) {
    & $rcedit $vulnixExe `
        --set-icon $VulnixIco `
        --set-version-string ProductName "Vulnix" `
        --set-version-string FileDescription "Vulnix - Vulnerability Scanner" `
        --set-version-string CompanyName "Vulnix" `
        --set-version-string LegalCopyright "Copyright (c) 2026 Vulnix" `
        --set-version-string OriginalFilename "vulnix.exe" 2>&1 | Out-Null
    Write-Host "  [icone] vulnix.exe agora usa vulnix.ico (rcedit)" -ForegroundColor DarkGray
} else {
    Write-Host "  [aviso] rcedit nao encontrado, vulnix.exe mantem icone padrao" -ForegroundColor Yellow
}

# ── 3. Roda electron-builder ──────────────────────────────────────────────────
Write-Host ""
Write-Host "  [1/2] Empacotando win-unpacked em NSIS..." -ForegroundColor Cyan
Write-Host "        (usa --prepackaged, nao refaz o build pesado)" -ForegroundColor DarkGray

Push-Location $ElectronDir
try {
    $ebArgs = @(
        "--prepackaged", "$WinUnpacked",
        "--win", "nsis",
        # Auto-abre o app ao terminar de instalar (default eh true,
        # mas explicitamos pra garantir)
        "--config.nsis.runAfterFinish=true"
    )
    if (Test-Path $CustomNsh) {
        $ebArgs += "--config.nsis.include=$CustomNsh"
        Write-Host "  [nsis] usando include customizado: installer.nsh" -ForegroundColor DarkGray
    }
    & $ElectronBuilder @ebArgs
    $buildOk = $LASTEXITCODE -eq 0
} finally {
    Pop-Location
}

if (-not $buildOk) {
    Write-Host "  [ERRO] electron-builder falhou (exit $LASTEXITCODE)" -ForegroundColor Red
    exit 1
}

# ── 4. Move o instalador para dist/windows/ ───────────────────────────────────
Write-Host ""
Write-Host "  [2/2] Movendo instalador para dist/windows/..." -ForegroundColor Cyan

# Procura em ambos os locais conhecidos. Quando --prepackaged eh usado, o
# electron-builder ignora directories.output e usa "./dist" do cwd.
$searchPaths = @(
    $ElectronDist,
    (Join-Path $ElectronDir "dist")
)

$produced = $null
foreach ($p in $searchPaths) {
    if (-not (Test-Path $p)) { continue }
    $candidate = Get-ChildItem -Path $p -Filter "*.exe" -ErrorAction SilentlyContinue |
                 Where-Object { $_.Name -notmatch "uninstall" } |
                 Select-Object -First 1
    if ($candidate) {
        $produced = $candidate
        break
    }
}

if (-not $produced) {
    Write-Host "  [ERRO] Nenhum .exe de instalador encontrado." -ForegroundColor Red
    foreach ($p in $searchPaths) {
        if (Test-Path $p) {
            Write-Host "  Em $p :" -ForegroundColor DarkGray
            Get-ChildItem -Path $p | ForEach-Object { Write-Host "    - $($_.Name)" -ForegroundColor DarkGray }
        }
    }
    exit 1
}

# Renomeia para o padrao Vulnix-1.0.0-setup.exe (sem espacos, mais limpo)
$outFile = Join-Path $OutDir "Vulnix-1.0.0-setup.exe"
if (Test-Path $outFile) { Remove-Item $outFile -Force }
Move-Item -Path $produced.FullName -Destination $outFile -Force

# Limpa blockmaps e diretorios temporarios que sobraram
foreach ($p in $searchPaths) {
    if (-not (Test-Path $p)) { continue }
    Get-ChildItem -Path $p -Filter "*.blockmap" -ErrorAction SilentlyContinue | Remove-Item -Force
    $iconDir = Join-Path $p ".icon-ico"
    if (Test-Path $iconDir) { Remove-Item $iconDir -Recurse -Force }
}

$sz = [math]::Round((Get-Item $outFile).Length / 1MB, 1)
Write-Host ""
Write-Host "  Instalador NSIS gerado com sucesso!" -ForegroundColor Green
Write-Host "  $outFile  ($sz MB)" -ForegroundColor White
Write-Host ""
