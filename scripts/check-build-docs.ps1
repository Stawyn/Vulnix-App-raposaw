[CmdletBinding()]
param(
    [string]$ProjectRoot = ''
)

$ErrorActionPreference = 'Stop'
$root = if ([string]::IsNullOrWhiteSpace($ProjectRoot)) {
    [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
} else {
    [System.IO.Path]::GetFullPath($ProjectRoot.Trim('"'))
}

$issues = New-Object System.Collections.Generic.List[string]
$warnings = New-Object System.Collections.Generic.List[string]

function Add-Error([string]$Message) { [void]$script:issues.Add($Message) }
function Add-Warning([string]$Message) { [void]$script:warnings.Add($Message) }
function Unquote([string]$Value) { return $Value.Trim().Trim('"').Trim("'") }
function Test-LocalPath([string]$Value, [string]$Context, [switch]$Optional) {
    $path = Unquote $Value
    if ([string]::IsNullOrWhiteSpace($path)) {
        if ($Optional) { Add-Warning "$Context está vazio (opcional)" } else { Add-Error "$Context está vazio" }
        return
    }
    if ($path -match '^(https?://|external:|<|\*)') { return }
    $candidate = Join-Path $root ($path.Replace('/', '\'))
    if (-not (Test-Path -LiteralPath $candidate)) {
        if ($Optional) { Add-Warning "$Context aponta para caminho legado ausente (permitido): $path" }
        else { Add-Error "$Context aponta para caminho inexistente: $path" }
    }
}

$manifestPath = Join-Path $root 'packaging\build-flows.yaml'
$manifestLines = @()
if (-not (Test-Path -LiteralPath $manifestPath)) {
    Add-Error 'Manifesto ausente: packaging/build-flows.yaml'
} else {
    $manifestLines = @(Get-Content -LiteralPath $manifestPath)
    foreach ($required in @('version:', 'project:', 'flows:', 'documentation:', 'legacy_layers:')) {
        if (-not ($manifestLines -match "^$([regex]::Escape($required))")) {
            Add-Error "Manifesto sem seção obrigatória: $required"
        }
    }

    $ids = @($manifestLines | ForEach-Object {
        if ($_ -match '^\s+- id:\s*(\S+)\s*$') { $matches[1] }
    })
    if ($ids.Count -eq 0) { Add-Error 'Manifesto não contém fluxos com id.' }
    if (($ids | Sort-Object -Unique).Count -ne $ids.Count) { Add-Error 'Manifesto contém ids de fluxo duplicados.' }

    $flowBlocks = @()
    $current = $null
    foreach ($line in $manifestLines) {
        if ($line -match '^\s+- id:\s*(\S+)\s*$') {
            if ($null -ne $current) { $flowBlocks += ,$current }
            $current = @{ Id = $matches[1]; Entrypoint = ''; Implementation = '' }
            continue
        }
        if ($null -ne $current -and $line -match '^\s{4}(entrypoint|implementation):\s*(.+)$') {
            $current[$matches[1]] = Unquote $matches[2]
        }
    }
    if ($null -ne $current) { $flowBlocks += ,$current }
    foreach ($flow in $flowBlocks) {
        if ([string]::IsNullOrWhiteSpace($flow.Entrypoint)) { Add-Error "Fluxo $($flow.Id) sem entrypoint." } else { Test-LocalPath $flow.Entrypoint "Fluxo $($flow.Id).entrypoint" }
        if ([string]::IsNullOrWhiteSpace($flow.Implementation)) { Add-Error "Fluxo $($flow.Id) sem implementation." } else { Test-LocalPath $flow.Implementation "Fluxo $($flow.Id).implementation" }
    }

    foreach ($line in $manifestLines) {
        if ($line -match '^\s+- path:\s*(.+)$') { Test-LocalPath $matches[1] 'Manifesto path' -Optional }
    }
}

$requiredFiles = @(
    'vulnix.bat',
    'scripts\vulnix-menu.ps1',
    'scripts\docs-menu.bat',
    'scripts\lib\Show-Documentation.ps1',
    'scripts\lib\Ensure-Glow.ps1',
    'scripts\test-packaged-backend-resources.ps1',
    'scripts\lib\vulnix-api.spec',
    'packaging\windows\vulnix-api.spec',
    'Backend\app\resources\catalog\nmap\curated_profiles.json',
    'Backend\app\resources\catalog\nmap\nmap-services',
    'Backend\app\resources\catalog\nuclei\curated_narratives.json',
    'vulnix-docs\sidebars.js',
    'vulnix-docs\docusaurus.config.js'
)
foreach ($relative in $requiredFiles) {
    if (-not (Test-Path -LiteralPath (Join-Path $root $relative))) {
        Add-Error "Arquivo estrutural ausente: $relative"
    }
}

$docs = @(
    'vulnix-docs\docs\dev\build-overview.md',
    'vulnix-docs\docs\dev\menu.md',
    'vulnix-docs\docs\dev\development.md',
    'vulnix-docs\docs\dev\tool-bootstrap.md',
    'vulnix-docs\docs\dev\native-build.md',
    'vulnix-docs\docs\dev\installer.md',
    'vulnix-docs\docs\dev\tools.md',
    'vulnix-docs\docs\dev\artifacts.md',
    'vulnix-docs\docs\dev\script-reference.md',
    'vulnix-docs\docs\dev\cache.md',
    'vulnix-docs\docs\dev\offline-tools.md',
    'vulnix-docs\docs\dev\documentation.md',
    'vulnix-docs\docs\dev\auditoria-governanca.md',
    'vulnix-docs\docs\dev\backend-resources.md',
    'vulnix-docs\docs\dev\legacy-migration.md'
)
foreach ($relative in $docs) {
    if (-not (Test-Path -LiteralPath (Join-Path $root $relative))) { Add-Error "Documento estrutural ausente: $relative" }
}

# Contrato mínimo do empacotamento offline. Esta é uma checagem estrutural;
# o teste funcional que inicia o executável está em
# scripts/test-packaged-backend-resources.ps1.
$specChecks = @(
    @{ Path = 'scripts\lib\vulnix-api.spec'; Label = 'spec canônico' },
    @{ Path = 'packaging\windows\vulnix-api.spec'; Label = 'spec de compatibilidade' }
)
$requiredRuntimeResources = @(
    'curated_profiles.json',
    'nmap-services',
    'curated_narratives.json'
)
foreach ($spec in $specChecks) {
    $specPath = Join-Path $root $spec.Path
    if (-not (Test-Path -LiteralPath $specPath -PathType Leaf)) { continue }
    $specText = Get-Content -LiteralPath $specPath -Raw
    if ($specText -match '(?m)^\s*datas\s*=\s*\[\s*\]') {
        Add-Error "$($spec.Label) não declara dados em datas: $($spec.Path)"
    }
    if ($specText -notmatch 'runtime_resource_files') {
        Add-Error "$($spec.Label) não declara a lista de recursos runtime: $($spec.Path)"
    }
    foreach ($resource in $requiredRuntimeResources) {
        if ($specText -notmatch [regex]::Escape($resource)) {
            Add-Error "$($spec.Label) não referencia o recurso runtime: $resource"
        }
    }
}

$manifestText = Get-Content -LiteralPath $manifestPath -Raw -ErrorAction SilentlyContinue
if ($manifestText) {
    foreach ($requiredManifestField in @(
        'backend_resource_contract:',
        'legacy_migration_matrix:',
        'packaged_backend_test:'
    )) {
        if ($manifestText -notmatch [regex]::Escape($requiredManifestField)) {
            Add-Error "Manifesto sem contrato de governança: $requiredManifestField"
        }
    }
}

$sidebarPath = Join-Path $root 'vulnix-docs\sidebars.js'
if (Test-Path -LiteralPath $sidebarPath) {
    $sidebarText = Get-Content -LiteralPath $sidebarPath -Raw
    $sidebarIds = @([regex]::Matches($sidebarText, "'((?:dev|inicio|funcionalidades|referencia|produto)/[^']+)'", [System.Text.RegularExpressions.RegexOptions]::None) | ForEach-Object { $_.Groups[1].Value })
    foreach ($id in $sidebarIds) {
        if (-not (Test-Path -LiteralPath (Join-Path $root ("vulnix-docs\docs\$id.md")))) {
            Add-Error "Sidebar aponta para documento inexistente: $id"
        }
    }
}

# Verificação deliberadamente conservadora dos caminhos atuais. O changelog é
# histórico e fica fora desta regra; referências em camadas legadas também não
# são tratadas como referências canônicas.
$liveFiles = @(
    (Join-Path $root 'README.md'),
    (Join-Path $root 'scripts\docs-dev.bat'),
    (Join-Path $root 'scripts\lib\Benchmark-Vulnix.ps1'),
    (Join-Path $root 'scripts\lib\Clean-Cache.ps1')
)
$liveFiles += @(Get-ChildItem -LiteralPath (Join-Path $root 'vulnix-docs\docs\dev') -Filter '*.md' -File | Where-Object { $_.Name -notin @('changelog.md', 'auditoria-governanca.md') } | Select-Object -ExpandProperty FullName)
foreach ($file in $liveFiles) {
    if (-not (Test-Path -LiteralPath $file)) { continue }
    $content = Get-Content -LiteralPath $file -Raw
    if ($content -match '(?i)Laravel-app|aqui[\\/]vulnix-docs') {
        Add-Error "Referência de layout antigo em $([System.IO.Path]::GetRelativePath($root, $file))"
    }
}

$menu = Join-Path $root 'scripts\vulnix-menu.ps1'
if (Test-Path -LiteralPath $menu) {
    $menuText = Get-Content -LiteralPath $menu -Raw
    foreach ($key in @('scripts\bootstrap-build.bat', 'scripts\native-build.bat', 'scripts\installer-build.bat', 'scripts\docs-menu.bat')) {
        if ($menuText -notmatch [regex]::Escape($key)) { Add-Error "Menu não referencia $key" }
    }
}

Write-Host "[DOCS] Manifesto e grafo estrutural" -ForegroundColor Cyan
foreach ($warning in $warnings) { Write-Host "[AVISO] $warning" -ForegroundColor Yellow }
foreach ($issue in $issues) { Write-Host "[ERRO] $issue" -ForegroundColor Red }
if ($issues.Count -gt 0) {
    Write-Host "[FALHA] $($issues.Count) erro(s); validação interrompida." -ForegroundColor Red
    exit 1
}
Write-Host "[OK] $($docs.Count) documentos e $($ids.Count) fluxos estruturais validados." -ForegroundColor Green
exit 0
