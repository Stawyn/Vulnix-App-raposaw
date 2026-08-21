param(
    [switch]$Deep,
    [switch]$Quick,
    [switch]$Package,
    [switch]$DryRun
)

$ProjectRoot           = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot "..\.."))
$ProjectRootWithSlash  = $ProjectRoot.TrimEnd('\') + '\'

. (Join-Path $PSScriptRoot "VulnixConsole.ps1")

function Resolve-ProjectPath {
    param([string]$RelativePath)
    $target = [System.IO.Path]::GetFullPath((Join-Path $ProjectRoot $RelativePath))
    if ($target -eq $ProjectRoot) { throw "Caminho perigoso recusado: $target" }
    if (-not $target.StartsWith($ProjectRootWithSlash, [System.StringComparison]::OrdinalIgnoreCase)) {
        throw "Caminho fora do projeto recusado: $target"
    }
    return $target
}

function Remove-SafeDirectory {
    param([string]$RelativePath)
    $target = Resolve-ProjectPath $RelativePath
    if (-not (Test-Path -LiteralPath $target)) { Write-VxInfo "Nao existe: $RelativePath"; return }
    if ($DryRun) { Write-VxInfo "[simulacao] Removeria: $RelativePath"; return }
    Write-VxWarn "Removendo pasta: $RelativePath"
    Remove-Item -LiteralPath $target -Recurse -Force -ErrorAction SilentlyContinue
}

function Remove-SafeFile {
    param([string]$RelativePath)
    $target = Resolve-ProjectPath $RelativePath
    if (-not (Test-Path -LiteralPath $target)) { return }
    if ($DryRun) { Write-VxInfo "[simulacao] Removeria arquivo: $RelativePath"; return }
    Write-VxWarn "Removendo arquivo: $RelativePath"
    Remove-Item -LiteralPath $target -Force -ErrorAction SilentlyContinue
}

function Clear-SafeDirectoryContents {
    param([string]$RelativePath)
    $target = Resolve-ProjectPath $RelativePath
    if (-not (Test-Path -LiteralPath $target)) { Write-VxInfo "Nao existe: $RelativePath"; return }
    if ($DryRun) { Write-VxInfo "[simulacao] Limparia conteudo: $RelativePath"; return }
    Write-VxWarn "Limpando conteudo: $RelativePath"
    Get-ChildItem -LiteralPath $target -Force -ErrorAction SilentlyContinue |
        Where-Object { $_.Name -ne '.gitignore' } |
        Remove-Item -Recurse -Force -ErrorAction SilentlyContinue
}

function Clear-SafeFiles {
    param([string]$RelativePath, [string]$Filter)
    $target = Resolve-ProjectPath $RelativePath
    if (-not (Test-Path -LiteralPath $target)) { return }
    if ($DryRun) { Write-VxInfo "[simulacao] Removeria $Filter em: $RelativePath"; return }
    Write-VxWarn "Removendo $Filter em: $RelativePath"
    Get-ChildItem -LiteralPath $target -Filter $Filter -File -Force -ErrorAction SilentlyContinue |
        Remove-Item -Force -ErrorAction SilentlyContinue
}

function Remove-SafeFilesByPattern {
    param([string]$RelativePath, [string]$Filter)
    $target = Resolve-ProjectPath $RelativePath
    if (-not (Test-Path -LiteralPath $target)) { return }
    if ($DryRun) { Write-VxInfo "[simulacao] Removeria $Filter em: $RelativePath"; return }
    Write-VxWarn "Removendo $Filter em: $RelativePath"
    Get-ChildItem -LiteralPath $target -Filter $Filter -File -Force -ErrorAction SilentlyContinue |
        Remove-Item -Force -ErrorAction SilentlyContinue
}

# Remove todas as pastas com o nome exato dentro de uma base
function Remove-MatchingDirectories {
    param([string]$BaseRelativePath, [string]$DirectoryName)
    $base = Resolve-ProjectPath $BaseRelativePath
    if (-not (Test-Path -LiteralPath $base)) { return }
    $dirs = Get-ChildItem -LiteralPath $base -Directory -Recurse -Force -ErrorAction SilentlyContinue |
        Where-Object { $_.Name -eq $DirectoryName }
    foreach ($dir in $dirs) {
        $relative = $dir.FullName.Substring($ProjectRootWithSlash.Length)
        if ($DryRun) {
            Write-VxInfo "[simulacao] Removeria: $relative"
        } else {
            Write-VxWarn "Removendo: $relative"
            Remove-Item -LiteralPath $dir.FullName -Recurse -Force -ErrorAction SilentlyContinue
        }
    }
}

# ─────────────────────────────────────────────────
if ($Deep) {
    Write-VxBanner "Limpeza Total (reinstalar depois)"
} elseif ($Quick) {
    Write-VxBanner "Limpeza Rapida de Cache"
} elseif ($Package) {
    Write-VxBanner "Preparar pacote ZIP portatil"
} else {
    Write-VxBanner "Preparar para Outro PC"
}

if ($DryRun) {
    Write-Host "  Modo: SIMULACAO (nada sera apagado)" -ForegroundColor Cyan
    Write-Host ""
}

if ($Deep) {
    Write-Host "  Modo: LIMPEZA TOTAL" -ForegroundColor Yellow
    Write-VxInfo "Apaga caches, builds, dependencias e ferramentas baixadas."
    Write-VxInfo "Apos isso rode: .\vulnix.bat -> [1] -> [3]"
    Write-Host ""
    if (-not $DryRun) {
        $confirm = Read-Host "  Digite DELETAR para confirmar"
        if ($confirm -ne 'DELETAR') {
            Write-VxWarn "Operacao cancelada."
            exit 0
        }
    }
} elseif ($Quick) {
    Write-Host "  Modo: LIMPEZA RAPIDA" -ForegroundColor Green
    Write-VxInfo "Apaga apenas caches Laravel/Python/Docs regeneraveis."
    Write-VxInfo "Mantem vendor, node_modules, .build/tools e Tools_bin."
    Write-Host ""
} elseif ($Package) {
    Write-Host "  Modo: PACOTE PORTATIL" -ForegroundColor Green
    Write-VxInfo "Remove caches e logs temporarios; mantem banco, motores, runtimes e assets compilados."
    Write-Host ""
} else {
    Write-Host "  Modo: PREPARAR PARA OUTRO PC" -ForegroundColor Green
    Write-VxInfo "Remove caches, logs, builds e artefatos temporarios para deixar a pasta mais leve."
    Write-VxInfo "Mantem dependencias (vendor/node_modules), runtimes (.build/tools) e motores (Tools_bin)."
    Write-VxInfo "No PC destino, rode .\vulnix.bat -> [3] para subir tudo."
    Write-Host ""
}

# ─────────────────────────────────────────────────
Write-VxSection "BUILD E DISTRIBUICAO"

if (-not $Quick) {
    Remove-SafeDirectory "dist"
    Remove-SafeDirectory "frontend\nativephp\electron\dist"
    Remove-SafeDirectory "frontend\vendor\nativephp\desktop\resources\build"
    Remove-SafeDirectory "frontend\extras\backend"
    Remove-SafeDirectory ".build\backend"
}

# ─────────────────────────────────────────────────
Write-VxSection "ASSETS COMPILADOS"

if (-not $Quick -and -not $Package) {
    Remove-SafeDirectory "frontend\public\build"
    Remove-SafeFile      "frontend\public\hot"
}

# ─────────────────────────────────────────────────
Write-VxSection "CACHES LARAVEL / PHP"

Clear-SafeDirectoryContents "frontend\storage\framework\cache"
Clear-SafeDirectoryContents "frontend\storage\framework\sessions"
Clear-SafeDirectoryContents "frontend\storage\framework\views"
Clear-SafeDirectoryContents "frontend\storage\framework\testing"
Clear-SafeDirectoryContents "frontend\storage\app\public"
Clear-SafeDirectoryContents "frontend\bootstrap\cache"
Clear-SafeFiles             "frontend\storage\logs" "*.log"

if (-not $Quick) {
    Clear-SafeDirectoryContents "frontend\storage\livewire-tmp"
}

# ─────────────────────────────────────────────────
Write-VxSection "CACHES PYTHON"

Remove-MatchingDirectories "backend"     "__pycache__"
Remove-MatchingDirectories "backend"     ".pytest_cache"
Remove-MatchingDirectories "backend"     ".mypy_cache"
Remove-MatchingDirectories "backend"     ".ruff_cache"
Clear-SafeFiles            "backend"     "*.pyc"
Clear-SafeFiles            "backend"     "*.pyo"

if (-not $Quick -and -not $Package) {
    Clear-SafeDirectoryContents "backend\logs"
    Remove-SafeFilesByPattern "backend" "*.db-wal"
    Remove-SafeFilesByPattern "backend" "*.db-shm"
    Remove-SafeFilesByPattern "backend" "*.db-journal"
} elseif ($Package) {
    Clear-SafeDirectoryContents "backend\logs"
}

# ─────────────────────────────────────────────────
Write-VxSection "CACHES DOCUSAURUS"

if (-not $Quick) {
    Remove-SafeDirectory "vulnix-docs\.docusaurus"
    Remove-SafeDirectory "vulnix-docs\build"
}

# ─────────────────────────────────────────────────
Write-VxSection "LOGS DE BUILD"

Clear-SafeFiles ".build\logs" "*.log"

if (-not $Quick) {
    Write-VxSection "CACHES DE FERRAMENTAS (regeneraveis)"

    Remove-SafeDirectory ".build\composer-cache"
    Remove-SafeDirectory ".build\npm-cache"
    Remove-SafeDirectory ".build\playwright-browsers"
    Clear-SafeDirectoryContents ".build\pip-cache"
}

# ─────────────────────────────────────────────────
if ($Deep) {
    Write-VxSection "DEPENDENCIAS E FERRAMENTAS  (limpeza pesada)"

    # Pasta .build inteira (ferramentas, composer cache, npm cache, pyinstaller)
    Remove-SafeDirectory ".build"

    # NativePHP inteiro (regenerado por native:prepare + native:build)
    Remove-SafeDirectory "frontend\nativephp"

    # node_modules
    Remove-SafeDirectory "frontend\node_modules"
    Remove-SafeDirectory "frontend\vendor\nativephp\desktop\resources\electron\node_modules"
    Remove-SafeDirectory "vulnix-docs\node_modules"

    # PHP vendor
    Remove-SafeDirectory "frontend\vendor"

    # Python venv local (se existir)
    Remove-SafeDirectory "backend\venv"
    Remove-SafeDirectory "backend\.venv"

    # Wheels offline baixados (pesados, redownloadaveis)
    Remove-SafeDirectory "scripts\offline\python-wheels"
}

# ─────────────────────────────────────────────────
if ($DryRun) {
    Write-VxDone "Simulacao concluida. Nada foi apagado."
} elseif ($Deep) {
    Write-VxDone "Limpeza total concluida. Rode .\vulnix.bat -> [1] e depois [3]."
} elseif ($Quick) {
    Write-VxDone "Limpeza rapida concluida."
} elseif ($Package) {
    Write-VxDone "Projeto preparado para empacotar."
} else {
    Write-VxDone "Projeto pronto para copiar. No outro PC: .\vulnix.bat -> [3]."
}
