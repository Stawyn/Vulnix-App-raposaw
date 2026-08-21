param(
    [Parameter(Position = 0)]
    [string]$Opcao = ""
)

$canonicalMenu = Join-Path $PSScriptRoot "..\vulnix-menu.ps1"
& (Resolve-Path -LiteralPath $canonicalMenu) -Opcao $Opcao
exit $LASTEXITCODE
