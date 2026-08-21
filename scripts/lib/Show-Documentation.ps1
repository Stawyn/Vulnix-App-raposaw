[CmdletBinding()]
param(
    [string]$Document = ''
)

$ErrorActionPreference = 'Stop'
$RootDir = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$DocsRoot = Join-Path $RootDir 'vulnix-docs\docs'
$GlowScript = Join-Path $PSScriptRoot 'Ensure-Glow.ps1'
$GlowExe = Join-Path $RootDir '.build\tools\glow\glow.exe'

$documents = [ordered]@{
    '1' = @{ Id = 'build-overview'; Label = 'Fluxo geral de build'; Path = 'dev\build-overview.md' }
    '2' = @{ Id = 'menu'; Label = 'Menu e pontos de entrada'; Path = 'dev\menu.md' }
    '3' = @{ Id = 'development'; Label = 'Desenvolvimento local'; Path = 'dev\development.md' }
    '4' = @{ Id = 'tool-bootstrap'; Label = 'Bootstrap de ferramentas'; Path = 'dev\tool-bootstrap.md' }
    '5' = @{ Id = 'native-build'; Label = 'Build NativePHP'; Path = 'dev\native-build.md' }
    '6' = @{ Id = 'installer'; Label = 'Instalador'; Path = 'dev\installer.md' }
    '7' = @{ Id = 'tools'; Label = 'Ferramentas e motores'; Path = 'dev\tools.md' }
    '8' = @{ Id = 'artifacts'; Label = 'Artefatos e .build'; Path = 'dev\artifacts.md' }
    '9' = @{ Id = 'script-reference'; Label = 'Referencia de scripts'; Path = 'dev\script-reference.md' }
    'A' = @{ Id = 'cache'; Label = 'Caches e limpeza'; Path = 'dev\cache.md' }
    'B' = @{ Id = 'offline-tools'; Label = 'Modo offline'; Path = 'dev\offline-tools.md' }
    'C' = @{ Id = 'documentation'; Label = 'Documentacao como produto'; Path = 'dev\documentation.md' }
    'D' = @{ Id = 'auditoria-governanca'; Label = 'Auditoria e governanca'; Path = 'dev\auditoria-governanca.md' }
    'E' = @{ Id = 'backend-resources'; Label = 'Recursos do backend empacotado'; Path = 'dev\backend-resources.md' }
    'F' = @{ Id = 'legacy-migration'; Label = 'Matriz de migracao do legado'; Path = 'dev\legacy-migration.md' }
}

function Resolve-Document {
    param([string]$Value)
    $key = $Value.Trim().ToUpperInvariant()
    if ($documents.Contains($key)) { return $documents[$key] }

    $normalized = $Value.Trim() -replace '\.md$',''
    foreach ($item in $documents.Values) {
        if ($item.Id -ieq $normalized) { return $item }
    }
    return $null
}

if ([string]::IsNullOrWhiteSpace($Document)) {
    Write-Host ''
    Write-Host 'Vulnix - documentacao no terminal' -ForegroundColor Cyan
    Write-Host '----------------------------------'
    foreach ($key in $documents.Keys) {
        Write-Host ("  [{0}] {1}" -f $key, $documents[$key].Label)
    }
    Write-Host '  [0] Sair'
    Write-Host ''
    $Document = Read-Host 'Escolha um documento'
    if ($Document -eq '0') { return }
}

$selected = Resolve-Document $Document
if (-not $selected) {
    throw "Documento desconhecido: $Document"
}

$documentPath = Join-Path $DocsRoot $selected.Path
if (-not (Test-Path -LiteralPath $documentPath)) {
    throw "Documento nao encontrado: $documentPath"
}

if (-not (Test-Path -LiteralPath $GlowExe) -and (Test-Path -LiteralPath $GlowScript)) {
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $GlowScript -Optional
}

Write-Host ''
Write-Host ("Abrindo: {0}" -f $selected.Label) -ForegroundColor DarkGray
if (Test-Path -LiteralPath $GlowExe) {
    # O pager padrão do Glow espera o comando Unix "cat", que não existe em
    # toda instalação Windows. A saída direta mantém a renderização Glow e
    # evita uma falsa falha antes do fallback de texto.
    & $GlowExe $documentPath
    if ($LASTEXITCODE -eq 0) { return }
}

Write-Host '[INFO] Glow indisponivel; exibindo Markdown em modo texto.' -ForegroundColor Yellow
Get-Content -LiteralPath $documentPath | more.com
