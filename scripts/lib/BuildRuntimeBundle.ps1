[CmdletBinding()]
param(
    [ValidateSet('status', 'pack', 'restore')]
    [string]$Action = 'status',

    [string]$ProjectRoot = '',

    [string]$BundlePath = '',

    [switch]$CoreOnly,

    [switch]$Force
)

$ErrorActionPreference = 'Stop'
$root = if ([string]::IsNullOrWhiteSpace($ProjectRoot)) {
    [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
} else {
    [System.IO.Path]::GetFullPath($ProjectRoot.Trim('"'))
}

. (Join-Path $PSScriptRoot 'BuildRuntime.ps1')
. (Join-Path $PSScriptRoot 'FilesystemHelpers.ps1')

$paths = Get-VulnixBuildRuntimePaths -ProjectRoot $root
$bundle = if ([string]::IsNullOrWhiteSpace($BundlePath)) { $paths.BundlePath } else { $BundlePath }

switch ($Action) {
    'status' {
        $runtimeStatus = Get-VulnixBuildRuntimeStatus -ProjectRoot $root
        $bundleStatus = Get-VulnixBuildRuntimeBundleStatus -ProjectRoot $root -BundlePath $bundle

        Write-Host ''
        Write-Host 'Vulnix - runtime de build' -ForegroundColor Cyan
        Write-Host '--------------------------'
        if ($runtimeStatus.CoreReady) {
            Write-Host '[OK] .build extraido e pronto' -ForegroundColor Green
        } else {
            Write-Host '[--] .build ausente ou incompleto' -ForegroundColor Yellow
            if ($runtimeStatus.Missing.Count -gt 0) {
                Write-Host ('     faltam: ' + ($runtimeStatus.Missing -join ', ')) -ForegroundColor DarkGray
            }
        }
        Write-Host ('     Playwright: ' + $(if ($runtimeStatus.PlaywrightReady) { 'disponivel' } else { 'nao extraido'}))

        if (-not $bundleStatus.Exists) {
            Write-Host '[--] arquivo compacto nao existe' -ForegroundColor Yellow
            Write-Host "     esperado: $($bundleStatus.BundlePath)" -ForegroundColor DarkGray
        } elseif ($bundleStatus.Valid) {
            Write-Host ('[OK] arquivo compacto valido (' + $bundleStatus.SizeMb + ' MB)') -ForegroundColor Green
            Write-Host ('     perfil: ' + $bundleStatus.Manifest.profile + '; entradas: ' + $bundleStatus.EntryCount) -ForegroundColor DarkGray
        } else {
            Write-Host '[ERRO] arquivo compacto invalido' -ForegroundColor Red
            Write-Host ('     ' + $bundleStatus.Error) -ForegroundColor DarkGray
            exit 1
        }
    }

    'pack' {
        $created = New-VulnixBuildRuntimeBundle `
            -ProjectRoot $root `
            -BundlePath $bundle `
            -CoreOnly:$CoreOnly `
            -Force:$true

        Write-Host ''
        Write-Host '[OK] Runtime de build representado por um unico arquivo.' -ForegroundColor Green
        Write-Host "     arquivo: $($created.BundlePath)"
        Write-Host "     perfil: $($created.Profile)"
        Write-Host "     arquivos internos: $($created.FileCount)"
        Write-Host "     conteudo: $($created.ContentMb) MB; ZIP: $($created.BundleMb) MB"
        Write-Host ''
        Write-Host 'Para liberar a pasta extraida, feche o programa e remova .build.' -ForegroundColor Yellow
        Write-Host 'Na proxima preparacao, o bootstrap restaurara o ZIP automaticamente.'
    }

    'restore' {
        $restored = Restore-VulnixBuildRuntimeBundle `
            -ProjectRoot $root `
            -BundlePath $bundle `
            -Force:$Force

        if ($restored.Skipped -and $restored.Reason -eq 'current-runtime-ready') {
            Write-Host '[OK] .build ja esta pronto; nenhuma restauracao foi necessaria.' -ForegroundColor Green
        } elseif (-not $restored.Restored) {
            Write-Host '[INFO] Nenhuma restauracao foi feita.' -ForegroundColor Yellow
        }
    }
}
