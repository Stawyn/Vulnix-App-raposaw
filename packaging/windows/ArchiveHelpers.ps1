$ErrorActionPreference = "Stop"

function Initialize-ZipSupport {
    if (-not ("System.IO.Compression.ZipFile" -as [type])) {
        Add-Type -AssemblyName System.IO.Compression.FileSystem
    }
}

function Expand-ZipFile {
    param(
        [Parameter(Mandatory = $true)]
        [string]$ZipPath,

        [Parameter(Mandatory = $true)]
        [string]$DestinationPath
    )

    Initialize-ZipSupport

    $zipFull = [System.IO.Path]::GetFullPath($ZipPath)
    $destinationFull = [System.IO.Path]::GetFullPath($DestinationPath)

    if (-not (Test-Path -LiteralPath $zipFull)) {
        throw "ZIP nao encontrado: $zipFull"
    }

    if (Test-Path -LiteralPath $destinationFull) {
        Remove-Item -LiteralPath $destinationFull -Recurse -Force
    }

    New-Item -ItemType Directory -Path $destinationFull -Force | Out-Null
    [System.IO.Compression.ZipFile]::ExtractToDirectory($zipFull, $destinationFull)
}

function New-ZipFromDirectory {
    param(
        [Parameter(Mandatory = $true)]
        [string]$SourceDirectory,

        [Parameter(Mandatory = $true)]
        [string]$DestinationPath,

        [switch]$IncludeRootDirectory
    )

    Initialize-ZipSupport

    $sourceFull = [System.IO.Path]::GetFullPath($SourceDirectory).TrimEnd('\')
    $destinationFull = [System.IO.Path]::GetFullPath($DestinationPath)
    $destinationDir = [System.IO.Path]::GetDirectoryName($destinationFull)

    if (-not (Test-Path -LiteralPath $sourceFull)) {
        throw "Pasta para compactar nao encontrada: $sourceFull"
    }

    New-Item -ItemType Directory -Path $destinationDir -Force | Out-Null

    if (Test-Path -LiteralPath $destinationFull) {
        Remove-Item -LiteralPath $destinationFull -Force
    }

    # ── Contornar limite MAX_PATH (260 chars) do Windows ─────────────────────
    # Livewire e outras dependencias PHP tem caminhos de fixtures com nomes
    # muito longos que, dentro do win-unpacked do Electron, ultrapassam 260 chars.
    # Solucao: mapear o diretorio fonte para uma letra de drive curta via subst,
    # reduzindo os caminhos de ~350 para ~180 caracteres.
    $substDrive = $null
    $zipSource = $sourceFull

    try {
        $usedLetters = (Get-PSDrive -PSProvider FileSystem -ErrorAction SilentlyContinue).Name
        $freeLetters = 'Z','Y','X','W','V','U','T','S' | Where-Object { $_ -notin $usedLetters }
        $freeLetter = $freeLetters | Select-Object -First 1

        if ($freeLetter) {
            $prevEAP = $ErrorActionPreference
            $ErrorActionPreference = "Continue"
            subst "${freeLetter}:" $sourceFull 2>&1 | Out-Null
            $ErrorActionPreference = $prevEAP

            if ($LASTEXITCODE -eq 0 -and (Test-Path -LiteralPath "${freeLetter}:\")) {
                $substDrive = $freeLetter
                $zipSource = "${freeLetter}:\"
                Write-Host "[ZIP] Usando drive virtual ${freeLetter}: para contornar limite de caminho do Windows."
            }
        }

        if ($IncludeRootDirectory) {
            # IncludeRootDirectory nao e suportado com subst — usar ZipArchive manual
            $rootName = [System.IO.Path]::GetFileName($sourceFull)
            $stream = [System.IO.File]::Open($destinationFull, [System.IO.FileMode]::Create)
            $zip = New-Object System.IO.Compression.ZipArchive($stream, [System.IO.Compression.ZipArchiveMode]::Create, $false)
            try {
                $scanRoot = if ($substDrive) { "${substDrive}:\" } else { $sourceFull }
                Get-ChildItem -LiteralPath $scanRoot -Recurse -File -Force -ErrorAction SilentlyContinue | ForEach-Object {
                    $relPath = $_.FullName.Substring($scanRoot.TrimEnd('\').Length + 1)
                    $entryName = "$rootName\$relPath" -replace '\\', '/'
                    $entry = $zip.CreateEntry($entryName, [System.IO.Compression.CompressionLevel]::Optimal)
                    $entryStream = $entry.Open()
                    $fileStream = [System.IO.File]::OpenRead($_.FullName)
                    try { $fileStream.CopyTo($entryStream) }
                    finally { $fileStream.Dispose(); $entryStream.Dispose() }
                }
            } finally {
                $zip.Dispose()
                $stream.Dispose()
            }
        } else {
            [System.IO.Compression.ZipFile]::CreateFromDirectory(
                $zipSource,
                $destinationFull,
                [System.IO.Compression.CompressionLevel]::Optimal,
                $false
            )
        }
    } finally {
        if ($substDrive) {
            $prevEAP = $ErrorActionPreference
            $ErrorActionPreference = "Continue"
            subst "${substDrive}:" /d 2>&1 | Out-Null
            $ErrorActionPreference = $prevEAP
        }
    }
}

