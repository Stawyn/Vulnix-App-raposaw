param(
    [switch]$Deep,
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
    Write-VxBanner "Limpeza Pesada"
} else {
    Write-VxBanner "Limpeza de Cache"
}

if ($DryRun) {
    Write-Host "  Modo: SIMULACAO (nada sera apagado)" -ForegroundColor Cyan
    Write-Host ""
}

if ($Deep) {
    Write-Host "  Modo: LIMPEZA PESADA" -ForegroundColor Yellow
    Write-VxInfo "Apaga caches, builds, dependencias e ferramentas baixadas."
    Write-VxInfo "Apos isso voce precisara rodar: .\vulnix.bat -> [1] -> [3 ou 4]"
    Write-Host ""
    if (-not $DryRun) {
        $confirm = Read-Host "  Digite DELETAR para confirmar"
        if ($confirm -ne 'DELETAR') {
            Write-VxWarn "Operacao cancelada."
            exit 0
        }
    }
} else {
    Write-Host "  Modo: LIMPEZA SEGURA" -ForegroundColor Green
    Write-VxInfo "Apaga builds e caches que os scripts recriam automaticamente."
    Write-VxInfo "Nao apaga vendor, node_modules nem .build/tools."
    Write-Host ""
}

# ─────────────────────────────────────────────────
Write-VxSection "BUILD E DISTRIBUICAO"

Remove-SafeDirectory "dist"
Remove-SafeDirectory "frontend\nativephp\electron\dist"
Remove-SafeDirectory "frontend\vendor\nativephp\desktop\resources\build"
Remove-SafeDirectory "frontend\extras\backend"
Remove-SafeDirectory ".build\backend"

# ─────────────────────────────────────────────────
Write-VxSection "ASSETS COMPILADOS"

Remove-SafeDirectory "frontend\public\build"
Remove-SafeFile      "frontend\public\hot"

# ─────────────────────────────────────────────────
Write-VxSection "CACHES LARAVEL / PHP"

Clear-SafeDirectoryContents "frontend\storage\framework\cache"
Clear-SafeDirectoryContents "frontend\storage\framework\sessions"
Clear-SafeDirectoryContents "frontend\storage\framework\views"
Clear-SafeDirectoryContents "frontend\storage\framework\testing"
Clear-SafeDirectoryContents "frontend\storage\app\public"
Clear-SafeDirectoryContents "frontend\bootstrap\cache"
Clear-SafeFiles             "frontend\storage\logs" "*.log"

# ─────────────────────────────────────────────────
Write-VxSection "CACHES PYTHON"

Remove-MatchingDirectories "Backend"     "__pycache__"
Remove-MatchingDirectories "Backend"     ".pytest_cache"
Remove-MatchingDirectories "Backend"     ".mypy_cache"
Remove-MatchingDirectories "Backend"     ".ruff_cache"
Clear-SafeFiles            "Backend"     "*.pyc"
Clear-SafeFiles            "Backend"     "*.pyo"

# ─────────────────────────────────────────────────
Write-VxSection "CACHES DOCUSAURUS"

Remove-SafeDirectory "vulnix-docs\.docusaurus"
Remove-SafeDirectory "vulnix-docs\build"

# ─────────────────────────────────────────────────
Write-VxSection "LOGS DE BUILD"

Clear-SafeFiles ".build\logs" "*.log"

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
    Remove-SafeDirectory "Backend\venv"
    Remove-SafeDirectory "Backend\.venv"

    # Wheels offline baixados (pesados, redownloadaveis)
    Remove-SafeDirectory "tools\offline\python-wheels"
}

# ─────────────────────────────────────────────────
if ($DryRun) {
    Write-VxDone "Simulacao concluida. Nada foi apagado."
} elseif ($Deep) {
    Write-VxDone "Limpeza pesada concluida. Rode .\vulnix.bat -> [1] para reconfigurar."
} else {
    Write-VxDone "Limpeza concluida."
}
