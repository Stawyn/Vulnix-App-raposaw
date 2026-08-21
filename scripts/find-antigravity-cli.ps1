param(
    [switch]$Deep,
    [int]$MaxDepth = 5,
    [int]$MaxResults = 50
)

$ErrorActionPreference = 'SilentlyContinue'

function Add-Candidate {
    param(
        [string]$Source,
        [string]$Path
    )

    if (-not $Path) {
        return
    }

    $resolved = Resolve-Path -LiteralPath $Path -ErrorAction SilentlyContinue
    if (-not $resolved) {
        return
    }

    $script:Candidates[$resolved.Path] = $Source
}

$Candidates = @{}
$CommandNames = @(
    'antigravity',
    'antigravity-cli',
    'google-antigravity',
    'ag'
)

foreach ($name in $CommandNames) {
    $command = Get-Command $name -ErrorAction SilentlyContinue
    if ($command) {
        Add-Candidate "PATH command: $name" $command.Source
    }
}

$CommonRoots = @(
    "$env:LOCALAPPDATA\Programs",
    "$env:LOCALAPPDATA\Google",
    "$env:LOCALAPPDATA\Antigravity",
    "$env:APPDATA\npm",
    "$env:ProgramFiles",
    "${env:ProgramFiles(x86)}",
    "$env:USERPROFILE\AppData\Local\Microsoft\WinGet\Packages",
    "$env:USERPROFILE\Documents\antigravity",
    "$env:USERPROFILE\Desktop"
) | Where-Object { $_ -and (Test-Path -LiteralPath $_) }

$Patterns = @(
    '*antigravity*.exe',
    '*antigravity*.cmd',
    '*antigravity*.bat',
    '*antigravity*.ps1'
)

function Search-Root {
    param(
        [string]$Root,
        [int]$Depth
    )

    $queue = New-Object System.Collections.Queue
    $queue.Enqueue([pscustomobject]@{ Path = $Root; Depth = 0 })

    while ($queue.Count -gt 0 -and $script:Candidates.Count -lt $MaxResults) {
        $current = $queue.Dequeue()

        foreach ($pattern in $Patterns) {
            $items = Get-ChildItem -LiteralPath $current.Path -Filter $pattern -File -ErrorAction SilentlyContinue
            foreach ($item in $items) {
                Add-Candidate "Search root: $Root" $item.FullName
                if ($script:Candidates.Count -ge $MaxResults) {
                    return
                }
            }
        }

        if ($current.Depth -ge $Depth) {
            continue
        }

        $dirs = Get-ChildItem -LiteralPath $current.Path -Directory -ErrorAction SilentlyContinue
        foreach ($dir in $dirs) {
            $queue.Enqueue([pscustomobject]@{ Path = $dir.FullName; Depth = ($current.Depth + 1) })
        }
    }
}

foreach ($root in $CommonRoots) {
    Search-Root -Root $root -Depth $MaxDepth
    if ($Candidates.Count -ge $MaxResults) {
        break
    }
}

if ($Deep) {
    foreach ($drive in Get-PSDrive -PSProvider FileSystem) {
        Search-Root -Root ($drive.Root) -Depth ($MaxDepth + 3)
        if ($Candidates.Count -ge $MaxResults) {
            break
        }
    }
}

if ($Candidates.Count -eq 0) {
    Write-Host 'Nenhum executavel/launcher do Antigravity foi encontrado.'
    Write-Host ''
    Write-Host 'Proximos passos:'
    Write-Host '1. Abra o terminal onde o Antigravity CLI funciona e rode:'
    Write-Host '   where antigravity'
    Write-Host '   where antigravity-cli'
    Write-Host '2. Se o Antigravity tiver um comando oficial diferente, reinicie o proxy com --command "CAMINHO_OU_COMANDO".'
    Write-Host '3. Para uma busca mais lenta no disco todo, rode este script com -Deep.'
    exit 1
}

Write-Host 'Candidatos encontrados:'
Write-Host ''

$index = 1
foreach ($path in ($Candidates.Keys | Sort-Object)) {
    Write-Host "[$index] $path"
    Write-Host "    $($Candidates[$path])"
    $index += 1
}

$first = ($Candidates.Keys | Sort-Object | Select-Object -First 1)
Write-Host ''
Write-Host 'Exemplo para reiniciar o proxy com o primeiro candidato:'
Write-Host ''
Write-Host ('python scripts\antigravity_api_proxy.py --command "{0}" --arg run --stdin' -f $first)
