param(
    [Parameter(Position = 0)]
    [string]$Opcao = ""
)

$ErrorActionPreference = "Stop"

# UTF-8 ajuda o Windows Terminal/cmd moderno a exibir o menu corretamente.
$OutputEncoding = [System.Text.Encoding]::UTF8
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$RootDir = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot ".."))
Set-Location $RootDir

$ONESHOT = ($Opcao -ne "")

try {
    $Host.UI.RawUI.WindowTitle = "Vulnix Toolkit"
} catch { }

function Test-MotorStatus {
    return [ordered]@{
        Nmap      = Test-Path -LiteralPath (Join-Path $RootDir "backend\Tools_bin\nmap\nmap.exe")
        Subfinder = Test-Path -LiteralPath (Join-Path $RootDir "backend\Tools_bin\subfinder\subfinder.exe")
        Nuclei    = Test-Path -LiteralPath (Join-Path $RootDir "backend\Tools_bin\nuclei\nuclei.exe")
        WebAudit  = Test-Path -LiteralPath (Join-Path $RootDir "backend\Tools_bin\owaspr\owaspr_start_portable.py")
    }
}

function Test-ToolStatus {
    return [ordered]@{
        PHP      = Test-Path -LiteralPath (Join-Path $RootDir ".build\tools\php\php.exe")
        Node     = Test-Path -LiteralPath (Join-Path $RootDir ".build\tools\node\npm.cmd")
        Python   = Test-Path -LiteralPath (Join-Path $RootDir ".build\tools\python\python.exe")
        Composer = Test-Path -LiteralPath (Join-Path $RootDir ".build\tools\composer\composer.phar")
    }
}

function Get-FrameWidth {
    param([int]$Fallback = 76)

    try {
        # Leave margin so box-drawing never wraps and breaks the right border.
        return [Math]::Max(60, [Math]::Min(88, [Console]::WindowWidth - 6))
    } catch {
        return $Fallback
    }
}

function Write-Text {
    param(
        [string]$Text = "",
        [ConsoleColor]$Color = [ConsoleColor]::Gray,
        [switch]$NoNewline
    )

    Write-Host $Text -ForegroundColor $Color -NoNewline:$NoNewline
}

function Get-DisplayWidth {
    param([string]$Text)

    if ([string]::IsNullOrEmpty($Text)) {
        return 0
    }

    $wide = [char[]]@([char]0x256D, [char]0x256E, [char]0x2570, [char]0x256F, [char]0x2500, [char]0x2502, [char]0x25CF, [char]0x25CB, [char]0x2726, [char]0x276F, [char]0x00B7, [char]0x2022, [char]0x2026, [char]0x2191, [char]0x2193)
    $width = 0
    foreach ($ch in $Text.ToCharArray()) {
        if ($wide -contains $ch) {
            $width += 1
        } elseif ([int][char]$ch -gt 0xFF) {
            $width += 1
        } else {
            $width += 1
        }
    }
    return $width
}

function Get-FittedText {
    param(
        [string]$Text,
        [int]$Width
    )

    if ($Width -le 0) {
        return ""
    }
    if ([string]::IsNullOrEmpty($Text)) {
        return (" " * $Width)
    }
    if ((Get-DisplayWidth $Text) -le $Width) {
        return $Text + (" " * ($Width - (Get-DisplayWidth $Text)))
    }

    $acc = ""
    foreach ($ch in $Text.ToCharArray()) {
        $next = $acc + $ch
        if ((Get-DisplayWidth ($next + "…")) -gt $Width) {
            break
        }
        $acc = $next
    }
    $acc = $acc + "…"
    return $acc + (" " * [Math]::Max(0, $Width - (Get-DisplayWidth $acc)))
}

function Write-FrameTop {
    param(
        [string]$Title = "",
        [int]$Width = 76,
        [ConsoleColor]$BorderColor = [ConsoleColor]::DarkGray,
        [ConsoleColor]$TitleColor = [ConsoleColor]::Cyan
    )

    $inner = [Math]::Max(8, $Width - 2)
    if ([string]::IsNullOrWhiteSpace($Title)) {
        Write-Text ("  ╭" + ("─" * $inner) + "╮") $BorderColor
        return
    }

    $label = " $Title "
    if ((Get-DisplayWidth $label) -gt ($inner - 2)) {
        $label = " " + $Title
        while ((Get-DisplayWidth ($label + "… ")) -gt ($inner - 2) -and $label.Length -gt 2) {
            $label = $label.Substring(0, $label.Length - 1)
        }
        $label = $label + "… "
    }

    # Glam inset title: ╭─ title ──────╮
    Write-Text "  ╭─" $BorderColor -NoNewline
    Write-Text $label $TitleColor -NoNewline
    $used = 1 + (Get-DisplayWidth $label)  # first dash after corner counts in inner
    $fill = [Math]::Max(0, $inner - $used)
    Write-Text (("─" * $fill) + "╮") $BorderColor
}

function Write-FrameLine {
    param(
        [int]$Width = 76,
        [ConsoleColor]$BorderColor = [ConsoleColor]::DarkGray,
        [scriptblock]$Render
    )

    $inner = [Math]::Max(8, $Width - 2)
    Write-Text "  │" $BorderColor -NoNewline
    if ($Render) {
        & $Render $inner
    } else {
        Write-Text (" " * $inner) DarkGray -NoNewline
    }
    Write-Text "│" $BorderColor
}

function Write-FrameBottom {
    param(
        [int]$Width = 76,
        [ConsoleColor]$BorderColor = [ConsoleColor]::DarkGray
    )

    $inner = [Math]::Max(8, $Width - 2)
    Write-Text ("  ╰" + ("─" * $inner) + "╯") $BorderColor
}

# Brand palette (vermelho rgb(220,50,50)).
$script:Esc = [char]27
$script:AnsiReset = "$($script:Esc)[0m"
$script:AnsiClaude = "$($script:Esc)[38;2;220;50;50m"
$script:AnsiText = "$($script:Esc)[38;2;230;230;230m"
$script:AnsiInactive = "$($script:Esc)[38;2;145;145;145m"
$script:AnsiSubtle = "$($script:Esc)[38;2;95;95;95m"
$script:AnsiOk = "$($script:Esc)[38;2;120;180;120m"
$script:AnsiWarn = "$($script:Esc)[38;2;220;170;80m"
$script:AnsiSelectBg = "$($script:Esc)[48;2;52;28;28m"
$script:StatusCache = $null
$script:MenuItemRows = @()
$script:MenuFooterRow = -1
$script:MenuHintRow = -1
$script:MenuInnerWidth = 72
$script:MenuWidth = 76
$script:MenuFitsInWindow = $true

function Write-Ansi {
    param([string]$Text = "", [switch]$NoNewline)
    if ($NoNewline) { [Console]::Write($Text) } else { [Console]::WriteLine($Text + $script:Esc + "[K") }
}

function Get-StatusCache {
    if ($null -eq $script:StatusCache) {
        $tools = Test-ToolStatus
        $motors = Test-MotorStatus
        $allOk = $true
        foreach ($value in $tools.Values) { if (-not $value) { $allOk = $false; break } }
        $motorsOk = $true
        foreach ($value in $motors.Values) { if (-not $value) { $motorsOk = $false; break } }
        $script:StatusCache = [pscustomobject]@{
            Tools = $tools
            Motors = $motors
            Bundle = (Test-Path -LiteralPath (Join-Path $RootDir ".build-runtime.zip"))
            AllOk = $allOk
            MotorsOk = $motorsOk
        }
    }
    return $script:StatusCache
}

function Clear-StatusCache { $script:StatusCache = $null }

function Write-StatusChip {
    param([string]$Name, [bool]$Ok)
    $mark = if ($Ok) { "●" } else { "○" }
    $mc = if ($Ok) { $script:AnsiOk } else { $script:AnsiSubtle }
    $nc = if ($Ok) { $script:AnsiInactive } else { $script:AnsiSubtle }
    Write-Ansi ($mc + $mark + $script:AnsiReset + $nc + " $Name  " + $script:AnsiReset) -NoNewline
}

function Write-BorderLine {
    param([string]$InnerContent, [int]$InnerWidth, [int]$ContentWidth)
    $pad = [Math]::Max(0, $InnerWidth - $ContentWidth)
    Write-Ansi ($script:AnsiSubtle + "  │" + $script:AnsiReset + $InnerContent + (" " * $pad) + $script:AnsiSubtle + "│" + $script:AnsiReset)
}

function Show-Header {
    $status = Get-StatusCache
    $tools = $status.Tools
    $motors = $status.Motors
    $width = Get-FrameWidth

    Write-Ansi ""
    Write-Ansi (
        "  " + $script:AnsiClaude + "✶" + $script:AnsiReset + "  " +
        $script:AnsiText + "Vulnix" + $script:AnsiReset +
        $script:AnsiInactive + "  toolkit" + $script:AnsiReset +
        $script:AnsiSubtle + "  ·  dev · build · diagnóstico" + $script:AnsiReset
    )

    Write-Ansi ("  ") -NoNewline
    foreach ($chip in @(
        @{ n = "php"; o = $tools.PHP },
        @{ n = "node"; o = $tools.Node },
        @{ n = "python"; o = $tools.Python },
        @{ n = "composer"; o = $tools.Composer }
    )) {
        Write-StatusChip $chip.n $chip.o
    }
    Write-Ansi ($script:AnsiSubtle + "·  " + $script:AnsiReset) -NoNewline
    foreach ($chip in @(
        @{ n = "nmap"; o = $motors.Nmap },
        @{ n = "sub"; o = $motors.Subfinder },
        @{ n = "nuclei"; o = $motors.Nuclei },
        @{ n = "web"; o = $motors.WebAudit }
    )) {
        Write-StatusChip $chip.n $chip.o
    }
    Write-Ansi ""

    $shortRoot = $RootDir
    $pathBudget = [Math]::Max(20, $width - 4)
    if ($shortRoot.Length -gt $pathBudget) {
        $shortRoot = "…" + $shortRoot.Substring($shortRoot.Length - ($pathBudget - 1))
    }
    Write-Ansi ($script:AnsiSubtle + "  " + $shortRoot + $script:AnsiReset)

    if (-not $status.AllOk) {
        if ($status.Bundle) {
            Write-Ansi ($script:AnsiWarn + "  ! runtime compacto disponível — opção 1 restaura" + $script:AnsiReset)
        } else {
            Write-Ansi ($script:AnsiWarn + "  ! faltam runtimes — opção 1" + $script:AnsiReset)
        }
    }
    if (-not $status.MotorsOk) {
        Write-Ansi ($script:AnsiWarn + "  ! motores incompletos — verifique E, S e C" + $script:AnsiReset)
    }
}

function Get-MenuItems {
    return @(
        [pscustomobject]@{ Key = "1"; Label = "Preparar ferramentas"; Description = "prepara o ambiente de desenvolvimento"; Section = "ambiente" }
        [pscustomobject]@{ Key = "2"; Label = "Checar build"; Description = "valida o ambiente antes de compilar"; Section = "ambiente" }

        [pscustomobject]@{ Key = "3"; Label = "Abrir Vulnix completo"; Description = "inicia interface, API e serviços locais"; Section = "desenvolvimento" }
        [pscustomobject]@{ Key = "B"; Label = "Rodar só o backend"; Description = "API local com recarga automática"; Section = "desenvolvimento" }

        [pscustomobject]@{ Key = "4"; Label = "Gerar pacote portátil"; Description = "cria a versão portátil para distribuição"; Section = "build" }
        [pscustomobject]@{ Key = "I"; Label = "Gerar instalador"; Description = "cria o instalador a partir do app compilado"; Section = "build" }
        [pscustomobject]@{ Key = "P"; Label = "Empacotar ZIP completo"; Description = "prepara um arquivo ZIP completo"; Section = "build" }
        [pscustomobject]@{ Key = "R"; Label = "Compactar runtime de build"; Description = "representa .build em um único arquivo restaurável"; Section = "build" }

        [pscustomobject]@{ Key = "5"; Label = "Preparar para outro PC"; Description = "remove temporários e preserva dependências"; Section = "manutenção" }
        [pscustomobject]@{ Key = "Q"; Label = "Limpar cache rápido"; Description = "limpa caches leves do projeto"; Section = "manutenção" }
        [pscustomobject]@{ Key = "6"; Label = "Limpar tudo"; Description = "remove dependências e ferramentas para reinstalar"; Section = "manutenção" }
        [pscustomobject]@{ Key = "7"; Label = "Criar cache offline"; Description = "guarda ferramentas para uso sem internet"; Section = "manutenção" }
        [pscustomobject]@{ Key = "E"; Label = "Instalar motor de testes"; Description = "instala o motor usado nas verificações web"; Section = "manutenção" }
        [pscustomobject]@{ Key = "S"; Label = "Instalar descoberta"; Description = "instala o componente de descoberta de subdomínios"; Section = "manutenção" }
        [pscustomobject]@{ Key = "C"; Label = "Instalar crawler"; Description = "instala o componente de rastreamento"; Section = "manutenção" }
        [pscustomobject]@{ Key = "8"; Label = "Diagnóstico"; Description = "executa benchmark e verifica o ambiente"; Section = "manutenção" }

        [pscustomobject]@{ Key = "9"; Label = "Abrir documentação"; Description = "inicia a documentação local"; Section = "docs" }
        [pscustomobject]@{ Key = "D"; Label = "Ler documentação no terminal"; Description = "abre os mesmos Markdown com Glow ou fallback"; Section = "docs" }
        [pscustomobject]@{ Key = "0"; Label = "Sair"; Description = "fecha o Vulnix Toolkit"; Section = "sistema" }
    )
}

function Set-ConsoleRow {
    param([int]$Top)
    if ($Top -lt 0) { return $false }
    try {
        $Host.UI.RawUI.CursorPosition = New-Object System.Management.Automation.Host.Coordinates(0, $Top)
        return $true
    } catch {
        try {
            [Console]::SetCursorPosition(0, $Top)
            return $true
        } catch {
            return $false
        }
    }
}

function Write-MenuLine {
    param([string]$Content)
    # Uma linha física: overwrite + limpa resto (padrão TUI PowerShell).
    Write-Ansi ($Content + $script:Esc + "[K")
}

function Write-MenuRow {
    param(
        [Parameter(Mandatory = $true)][pscustomobject]$Item,
        [Parameter(Mandatory = $true)][bool]$Selected,
        [int]$InnerWidth = 72,
        [int]$Top = -1
    )

    if ($Top -ge 0) {
        if (-not (Set-ConsoleRow -Top $Top)) { return $false }
    }

    $marker = if ($Selected) { "❯" } else { " " }
    $core = "{0} {1}  {2}" -f $marker, $Item.Key.PadRight(2), $Item.Label
    $line = Get-FittedText (" " + $core) $InnerWidth
    if ($Selected) {
        $body = $script:AnsiSubtle + "  │" + $script:AnsiReset + $script:AnsiSelectBg + $script:AnsiClaude + $line + $script:AnsiReset + $script:AnsiSubtle + "│" + $script:AnsiReset
    } else {
        $body = $script:AnsiSubtle + "  │" + $script:AnsiReset + $script:AnsiInactive + $line + $script:AnsiReset + $script:AnsiSubtle + "│" + $script:AnsiReset
    }
    Write-MenuLine $body
}

function Write-MenuFooter {
    param(
        [Parameter(Mandatory = $true)][pscustomobject]$Selected,
        [int]$InnerWidth = 72,
        [int]$Top = -1
    )

    if ($Top -ge 0) {
        if (-not (Set-ConsoleRow -Top $Top)) { return $false }
    }
    $footer = Get-FittedText ("  ❯ " + $Selected.Label + "  ·  " + $Selected.Description) $InnerWidth
    $body = $script:AnsiSubtle + "  │" + $script:AnsiReset + $script:AnsiInactive + $footer + $script:AnsiReset + $script:AnsiSubtle + "│" + $script:AnsiReset
    Write-MenuLine $body
}

function Draw-ActionsPanel {
    param(
        [Parameter(Mandatory = $true)][object[]]$Items,
        [int]$SelectedIndex = 0
    )

    $width = Get-FrameWidth
    $inner = [Math]::Max(8, $width - 2)
    $script:MenuInnerWidth = $inner
    $script:MenuItemRows = @(0) * $Items.Count
    $selected = $Items[$SelectedIndex]

    Write-MenuLine ($script:AnsiSubtle + "  ╭─ " + $script:AnsiReset + $script:AnsiClaude + "ações" + $script:AnsiReset + $script:AnsiSubtle + ("─" * [Math]::Max(1, $inner - 8)) + "╮" + $script:AnsiReset)

    for ($i = 0; $i -lt $Items.Count; $i++) {
        $item = $Items[$i]
        $sectionStart = ($i -eq 0) -or ($Items[$i - 1].Section -ne $item.Section)
        if ($sectionStart) {
            if ($i -gt 0) {
                Write-MenuLine ($script:AnsiSubtle + "  │" + (" " * $inner) + "│" + $script:AnsiReset)
            }
            $sec = Get-FittedText ("  " + $item.Section) $inner
            Write-MenuLine ($script:AnsiSubtle + "  │" + $script:AnsiReset + $script:AnsiSubtle + $sec + $script:AnsiReset + $script:AnsiSubtle + "│" + $script:AnsiReset)
        }
        try { $script:MenuItemRows[$i] = $Host.UI.RawUI.CursorPosition.Y } catch { $script:MenuItemRows[$i] = -1 }
        $null = Write-MenuRow -Item $item -Selected ($i -eq $SelectedIndex) -InnerWidth $inner
    }

    Write-MenuLine ($script:AnsiSubtle + "  │" + ("─" * $inner) + "│" + $script:AnsiReset)
    try { $script:MenuFooterRow = $Host.UI.RawUI.CursorPosition.Y } catch { $script:MenuFooterRow = -1 }
    $null = Write-MenuFooter -Selected $selected -InnerWidth $inner
    Write-MenuLine ($script:AnsiSubtle + "  ╰" + ("─" * $inner) + "╯" + $script:AnsiReset)

    Write-Ansi ""
    try { $script:MenuHintRow = $Host.UI.RawUI.CursorPosition.Y } catch { $script:MenuHintRow = -1 }
    Write-MenuLine (
        "  " + $script:AnsiText + "↑↓" + $script:AnsiReset + $script:AnsiSubtle + " move  " + $script:AnsiReset +
        $script:AnsiText + "enter" + $script:AnsiReset + $script:AnsiSubtle + " run  " + $script:AnsiReset +
        $script:AnsiText + "esc" + $script:AnsiReset + $script:AnsiSubtle + " quit  " + $script:AnsiReset +
        $script:AnsiText + "?" + $script:AnsiReset + $script:AnsiSubtle + " help" + $script:AnsiReset
    )
}

function Update-MenuSelection {
    param(
        [Parameter(Mandatory = $true)][object[]]$Items,
        [int]$FromIndex,
        [int]$ToIndex
    )

    if ($FromIndex -eq $ToIndex) { return $true }

    # Se o menu não cabe na janela, o scroll invalida todas as posições.
    # Retorna $false para forçar redesenho completo.
    if (-not $script:MenuFitsInWindow) { return $false }

    if ($script:MenuItemRows.Count -ne $Items.Count) { return $false }

    $inner = $script:MenuInnerWidth
    $fromTop = $script:MenuItemRows[$FromIndex]
    $toTop = $script:MenuItemRows[$ToIndex]
    if ($fromTop -lt 0 -or $toTop -lt 0) { return $false }

    $ok = Write-MenuRow -Item $Items[$FromIndex] -Selected:$false -InnerWidth $inner -Top $fromTop
    if (-not $ok) { return $false }
    $ok = Write-MenuRow -Item $Items[$ToIndex] -Selected:$true -InnerWidth $inner -Top $toTop
    if (-not $ok) { return $false }
    if ($script:MenuFooterRow -ge 0) {
        $null = Write-MenuFooter -Selected $Items[$ToIndex] -InnerWidth $inner -Top $script:MenuFooterRow
    }
    if ($script:MenuHintRow -ge 0) {
        Set-ConsoleRow -Top $script:MenuHintRow | Out-Null
    }
    return $true
}

function Show-MenuHelp {
    Clear-Host
    Show-Header
    Write-Host ""
    $width = Get-FrameWidth
    $inner = $width - 2
    Write-Ansi ($script:AnsiSubtle + "  ╭─ " + $script:AnsiReset + $script:AnsiClaude + "atalhos" + $script:AnsiReset + $script:AnsiSubtle + ("─" * [Math]::Max(1, $inner - 10)) + "╮" + $script:AnsiReset)
    foreach ($row in @(
        @{ k = "↑ ↓"; v = "mover" },
        @{ k = "Enter"; v = "executar" },
        @{ k = "1-9 B P R Q E S C I D"; v = "atalho" },
        @{ k = "Home End"; v = "primeiro / último" },
        @{ k = "j k"; v = "vim" },
        @{ k = "Esc"; v = "sair" },
        @{ k = "?"; v = "ajuda" }
    )) {
        $plain = Get-FittedText ("  " + $row.k.PadRight(18) + $row.v) $inner
        Write-Ansi ($script:AnsiSubtle + "  │" + $script:AnsiReset + $script:AnsiInactive + $plain + $script:AnsiReset + $script:AnsiSubtle + "│" + $script:AnsiReset)
    }
    Write-Ansi ($script:AnsiSubtle + "  ╰" + ("─" * $inner) + "╯" + $script:AnsiReset)
    Wait-ForMenu
}

function Show-Menu {
    param(
        [Parameter(Mandatory = $true)][object[]]$Items,
        [int]$SelectedIndex = 0,
        [switch]$RefreshOnly
    )

    if ($RefreshOnly) {
        try { [Console]::SetCursorPosition(0, 0) } catch { Write-Ansi ($script:Esc + "[1;1H") -NoNewline }
    } else {
        Clear-Host
    }
    Write-Ansi ($script:Esc + "[?25l") -NoNewline

    # Guarda posição Y inicial para calcular se o conteúdo cabe na janela.
    $startY = 0
    try { $startY = $Host.UI.RawUI.CursorPosition.Y } catch { }

    Show-Header
    Write-Ansi ""
    $null = Draw-ActionsPanel -Items $Items -SelectedIndex $SelectedIndex

    # Verifica se o conteúdo total cabe na janela visível.
    # Se não couber, desabilita atualizações parciais (evita itens fantasma).
    try {
        $endY = $Host.UI.RawUI.CursorPosition.Y
        $totalLines = $endY - $startY + 1
        $winH = $Host.UI.RawUI.WindowSize.Height
        $script:MenuFitsInWindow = ($totalLines -le $winH)
    } catch {
        $script:MenuFitsInWindow = $false
    }
}

function Invoke-InteractiveMenu {
    param([Parameter(Mandatory = $true)][object[]]$Items)

    $selectedIndex = 0
    $cursorVisible = $true
    try {
        $cursorVisible = [Console]::CursorVisible
        [Console]::CursorVisible = $false
    } catch { }

    try {
        $null = Show-Menu -Items $Items -SelectedIndex $selectedIndex

        while ($true) {
            try {
                if ([Console]::IsInputRedirected) {
                    return (Read-Host "Escolha uma opcao").Trim()
                }
            } catch { }

            try {
                $key = $Host.UI.RawUI.ReadKey("NoEcho,IncludeKeyDown")
            } catch {
                return (Read-Host "Escolha uma opcao").Trim()
            }

            # Só key-down (evita duplo passo / redraw duplo).
            if ($key.KeyDown -eq $false) { continue }
            if ($key.VirtualKeyCode -in @(16, 17, 18, 91, 92)) { continue }

            $prev = $selectedIndex
            $moved = $false

            if ($key.VirtualKeyCode -eq 38) { $selectedIndex = ($selectedIndex - 1 + $Items.Count) % $Items.Count; $moved = $true }
            elseif ($key.VirtualKeyCode -eq 40) { $selectedIndex = ($selectedIndex + 1) % $Items.Count; $moved = $true }
            elseif ($key.VirtualKeyCode -eq 33) { $selectedIndex = [Math]::Max(0, $selectedIndex - 6); $moved = $true }
            elseif ($key.VirtualKeyCode -eq 34) { $selectedIndex = [Math]::Min($Items.Count - 1, $selectedIndex + 6); $moved = $true }
            elseif ($key.VirtualKeyCode -eq 36) { $selectedIndex = 0; $moved = $true }
            elseif ($key.VirtualKeyCode -eq 35) { $selectedIndex = $Items.Count - 1; $moved = $true }
            elseif ($key.VirtualKeyCode -eq 13) { return $Items[$selectedIndex].Key }
            elseif ($key.VirtualKeyCode -eq 27) { return "0" }
            elseif ($key.Character -eq 3) { return "0" }
            else {
                $character = [string]$key.Character
                if ($character -eq "?") {
                    Write-Ansi ($script:Esc + "[?25h") -NoNewline
                    Show-MenuHelp
                    $null = Show-Menu -Items $Items -SelectedIndex $selectedIndex
                    continue
                }
                if ($character -match "^[jJ]$") { $selectedIndex = ($selectedIndex + 1) % $Items.Count; $moved = $true }
                elseif ($character -match "^[kK]$") { $selectedIndex = ($selectedIndex - 1 + $Items.Count) % $Items.Count; $moved = $true }
                elseif (-not [string]::IsNullOrEmpty($character)) {
                    $shortcut = $character.ToUpperInvariant()
                    for ($i = 0; $i -lt $Items.Count; $i++) {
                        if ($Items[$i].Key -eq $shortcut) { return $Items[$i].Key }
                    }
                }
            }

            if ($moved) {
                $null = Show-Menu -Items $Items -SelectedIndex $selectedIndex -RefreshOnly
            }
        }
    } finally {
        try { Write-Ansi ($script:Esc + "[?25h") -NoNewline } catch { }
        try { [Console]::CursorVisible = $cursorVisible } catch { }
    }
}

function Confirm-MenuAction {
    param([string]$Key)

    if ($Key -ne "6") { return $true }

    $width = Get-FrameWidth
    Clear-Host
    Show-Header
    Write-Host ""
    Write-FrameTop -Title "confirmar" -Width $width -BorderColor Yellow -TitleColor Yellow
    Write-FrameLine -Width $width -BorderColor Yellow -Render {
        param($inner)
        Write-Text (Get-FittedText "  esta ação remove dependências e ferramentas locais" $inner) Yellow -NoNewline
    }
    Write-FrameLine -Width $width -BorderColor Yellow -Render {
        param($inner)
        Write-Text (Get-FittedText "  digite CONFIRMAR para continuar" $inner) DarkGray -NoNewline
    }
    Write-FrameBottom -Width $width -BorderColor Yellow
    Write-Host ""
    $answer = Read-Host "  ›"
    if ($answer.Trim().ToUpperInvariant() -eq "CONFIRMAR") { return $true }
    Write-Host ""
    Write-Text "  operação cancelada." DarkGray
    return $false
}

function Wait-ForMenu {
    Write-Host ""
    Write-Text "  Pressione qualquer tecla para voltar ao menu..." DarkGray
    try {
        while ($true) {
            $key = $Host.UI.RawUI.ReadKey("NoEcho,IncludeKeyDown")
            # Ignora teclas modificadoras: Shift(16), Ctrl(17), Alt(18), Win(91,92)
            if ($key.VirtualKeyCode -in @(16, 17, 18, 91, 92)) {
                continue
            }
            # Ignora Ctrl+C (Character = 3, ou C + Ctrl)
            $isCtrlDown = ($key.ControlKeyState -band 8) -or ($key.ControlKeyState -band 4)
            if ($key.Character -eq 3 -or ($key.VirtualKeyCode -eq 67 -and $isCtrlDown)) {
                continue
            }
            break
        }
    } catch {
        # ignore
    }
}

while ($true) {
    if (-not $ONESHOT) {
        $menuItems = @(Get-MenuItems)
        $Opcao = Invoke-InteractiveMenu -Items $menuItems
    }

    $exitCode = 0
    $scriptPath = $null
    $scriptArgs = @()

    switch ($Opcao) {
        "1" { $scriptPath = Join-Path $RootDir "scripts\bootstrap-build.bat" }
        "2" { $scriptPath = Join-Path $RootDir "scripts\check-build.bat" }
        "3" { $scriptPath = Join-Path $RootDir "scripts\desktop-dev.bat" }
        "4" { $scriptPath = Join-Path $RootDir "scripts\native-build.bat" }
        "I" { $scriptPath = Join-Path $RootDir "scripts\installer-build.bat" }
        "i" { $scriptPath = Join-Path $RootDir "scripts\installer-build.bat" }
        "P" { $scriptPath = Join-Path $RootDir "scripts\package-portable.bat" }
        "p" { $scriptPath = Join-Path $RootDir "scripts\package-portable.bat" }
        "package" { $scriptPath = Join-Path $RootDir "scripts\package-portable.bat" }
        "R" { $scriptPath = Join-Path $RootDir "scripts\build-runtime.bat"; $scriptArgs = @("pack") }
        "r" { $scriptPath = Join-Path $RootDir "scripts\build-runtime.bat"; $scriptArgs = @("pack") }
        "5" { $scriptPath = Join-Path $RootDir "scripts\clean-cache.bat" }
        "6" { $scriptPath = Join-Path $RootDir "scripts\clean-cache.bat"; $scriptArgs = @("--deep") }
        "Q" { $scriptPath = Join-Path $RootDir "scripts\clean-cache.bat"; $scriptArgs = @("--quick") }
        "q" { $scriptPath = Join-Path $RootDir "scripts\clean-cache.bat"; $scriptArgs = @("--quick") }
        "7" { $scriptPath = Join-Path $RootDir "scripts\export-offline-tools.bat" }
        "E" {
            $scriptPath = "powershell.exe"
            $scriptArgs = @(
                "-NoProfile",
                "-ExecutionPolicy",
                "Bypass",
                "-File",
                (Join-Path $RootDir "scripts\lib\Install-Nuclei.ps1")
            )
        }
        "e" {
            $scriptPath = "powershell.exe"
            $scriptArgs = @(
                "-NoProfile",
                "-ExecutionPolicy",
                "Bypass",
                "-File",
                (Join-Path $RootDir "scripts\lib\Install-Nuclei.ps1")
            )
        }
        "C" {
            $scriptPath = "powershell.exe"
            $scriptArgs = @(
                "-NoProfile",
                "-ExecutionPolicy",
                "Bypass",
                "-File",
                (Join-Path $RootDir "scripts\lib\Install-Owaspr.ps1")
            )
        }
        "c" {
            $scriptPath = "powershell.exe"
            $scriptArgs = @(
                "-NoProfile",
                "-ExecutionPolicy",
                "Bypass",
                "-File",
                (Join-Path $RootDir "scripts\lib\Install-Owaspr.ps1")
            )
        }
        "S" {
            $scriptPath = "powershell.exe"
            $scriptArgs = @(
                "-NoProfile",
                "-ExecutionPolicy",
                "Bypass",
                "-File",
                (Join-Path $RootDir "scripts\lib\Install-Subfinder.ps1")
            )
        }
        "s" {
            $scriptPath = "powershell.exe"
            $scriptArgs = @(
                "-NoProfile",
                "-ExecutionPolicy",
                "Bypass",
                "-File",
                (Join-Path $RootDir "scripts\lib\Install-Subfinder.ps1")
            )
        }
        "B"  { $scriptPath = Join-Path $RootDir "scripts\backend-dev.bat" }
        "b"  { $scriptPath = Join-Path $RootDir "scripts\backend-dev.bat" }
        "8" {
            $scriptPath = "powershell.exe"
            $scriptArgs = @(
                "-NoProfile",
                "-ExecutionPolicy",
                "Bypass",
                "-File",
                (Join-Path $RootDir "scripts\lib\Benchmark-Vulnix.ps1")
            )
        }
        "9" { $scriptPath = Join-Path $RootDir "scripts\docs-dev.bat" }
        "D" { $scriptPath = Join-Path $RootDir "scripts\docs-menu.bat" }
        "d" { $scriptPath = Join-Path $RootDir "scripts\docs-menu.bat" }
        "0" { exit 0 }
        default {
            Write-Host ""
            Write-Text "  Opcao invalida: " Red -NoNewline
            Write-Text $Opcao White
            $exitCode = 1
        }
    }

    if ($scriptPath) {
        if (-not (Confirm-MenuAction -Key $Opcao)) {
            if ($ONESHOT) {
                exit 0
            }
            Wait-ForMenu
            continue
        }
        Clear-Host
        & $scriptPath @scriptArgs
        $exitCode = $LASTEXITCODE
    }

    if ($ONESHOT) {
        exit $exitCode
    }

    if ($exitCode -ne 0) {
        Write-Host ""
        Write-Text "  Operacao terminou com codigo $exitCode." Yellow
    }

    Clear-StatusCache
    Wait-ForMenu
}
