function Get-ProtectedProcessIds {
    param([int]$StartProcessId = $PID)

    $protected = [System.Collections.Generic.HashSet[int]]::new()
    $currentId = $StartProcessId

    while ($currentId -gt 0) {
        if (-not $protected.Add($currentId)) {
            break
        }

        $proc = Get-CimInstance Win32_Process -Filter "ProcessId=$currentId" -ErrorAction SilentlyContinue |
            Select-Object -First 1

        if (-not $proc -or $proc.ParentProcessId -le 0) {
            break
        }

        $currentId = [int]$proc.ParentProcessId
    }

    return $protected
}

function Test-ProtectedToolkitProcess {
    param(
        [string]$CommandLine,
        [int]$ProcessId,
        [System.Collections.Generic.HashSet[int]]$ProtectedIds
    )

    if ($ProtectedIds.Contains($ProcessId)) {
        return $true
    }

    if ($CommandLine -match '(?i)(vulnix-menu\.ps1|Package-Portable\.ps1|clean-cache\.bat|package-portable\.bat|vulnix\.bat)') {
        return $true
    }

    return $false
}

function Stop-ProcessesUnderDirectory {
    param([string]$DirectoryPath)

    if (-not (Test-Path -LiteralPath $DirectoryPath)) {
        return
    }

    $prefix = [System.IO.Path]::GetFullPath($DirectoryPath).TrimEnd('\') + '\'
    $protectedIds = Get-ProtectedProcessIds
    $stopped = 0

    foreach ($proc in Get-CimInstance Win32_Process -ErrorAction SilentlyContinue) {
        $exe = $proc.ExecutablePath
        $cmd = $proc.CommandLine
        $processId = [int]$proc.ProcessId
        $usesPath = $false

        if (Test-ProtectedToolkitProcess -CommandLine ([string]$cmd) -ProcessId $processId -ProtectedIds $protectedIds) {
            continue
        }

        if ($exe -and $exe.StartsWith($prefix, [StringComparison]::OrdinalIgnoreCase)) {
            $usesPath = $true
        } elseif ($cmd -and $cmd.IndexOf($prefix, [StringComparison]::OrdinalIgnoreCase) -ge 0) {
            $usesPath = $true
        }

        if (-not $usesPath) {
            continue
        }

        if (Get-Command Write-VxWarn -ErrorAction SilentlyContinue) {
            Write-VxWarn "Encerrando $($proc.Name) (PID $processId) que usa a pasta do projeto"
        } else {
            Write-Host "Encerrando $($proc.Name) (PID $processId) que usa a pasta do projeto"
        }

        Stop-Process -Id $processId -Force -ErrorAction SilentlyContinue
        $stopped++
    }

    if ($stopped -gt 0) {
        Start-Sleep -Seconds 1
    }
}

function Remove-DirectoryResilient {
    param(
        [string]$Path,
        [string]$StaleSuffix = "._stale-"
    )

    if (-not (Test-Path -LiteralPath $Path)) {
        return
    }

    Stop-ProcessesUnderDirectory -DirectoryPath $Path

    $attempt = 0
    while ($attempt -lt 3) {
        $attempt++
        try {
            Remove-Item -LiteralPath $Path -Recurse -Force -ErrorAction Stop
            return
        } catch {
            if ($attempt -lt 3) {
                if (Get-Command Write-VxWarn -ErrorAction SilentlyContinue) {
                    Write-VxWarn "Tentativa $attempt falhou ao remover '$Path'. Tentando novamente..."
                }
                Stop-ProcessesUnderDirectory -DirectoryPath $Path
                Start-Sleep -Seconds 2
                continue
            }

            $parent = Split-Path -Parent $Path
            $name = Split-Path -Leaf $Path
            $staleName = $name + $StaleSuffix + (Get-Date -Format "yyyyMMdd-HHmmss")
            $stalePath = Join-Path $parent $staleName

            if (Get-Command Write-VxWarn -ErrorAction SilentlyContinue) {
                Write-VxWarn "Nao foi possivel apagar '$Path'. Renomeando pasta antiga..."
            }

            try {
                Rename-Item -LiteralPath $Path -NewName $staleName -Force -ErrorAction Stop
                if (Get-Command Write-VxInfo -ErrorAction SilentlyContinue) {
                    Write-VxInfo "Pasta antiga movida para: $stalePath (pode apagar depois)"
                }
                return
            } catch {
                throw "Nao foi possivel remover nem renomear '$Path'. Feche o Vulnix/backend e tente novamente. Detalhe: $($_.Exception.Message)"
            }
        }
    }
}

function Clear-StaleSiblingDirectories {
    param(
        [string]$ParentDirectory,
        [string]$BaseName,
        [string]$StaleSuffix = "._stale-"
    )

    if (-not (Test-Path -LiteralPath $ParentDirectory)) {
        return
    }

    $pattern = "$BaseName$StaleSuffix*"
    Get-ChildItem -LiteralPath $ParentDirectory -Directory -Filter $pattern -ErrorAction SilentlyContinue |
        ForEach-Object {
            Remove-DirectoryResilient -Path $_.FullName -StaleSuffix $StaleSuffix
        }
}
