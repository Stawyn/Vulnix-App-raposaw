$ErrorActionPreference = "Stop"

function Initialize-ZipSupport {
    if (-not ("System.IO.Compression.ZipArchive" -as [type])) {
        Add-Type -AssemblyName System.IO.Compression
    }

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

function Test-PortableZipExclude {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RelativePath
    )

    $rel = $RelativePath.Replace('/', '\').TrimStart('\')
    if ($rel -eq '') {
        return $true
    }

    $prefixExcludes = @(
        '.git\',
        'backups\',
        '.agents\',
        'analysis\',
        'dist\',
        'portatil\',
        'Backend\Tools_bin\owaspr\',
        '.cursor\',
        '.tmp\',
        '.tmp_nmap_catalog_test\',
        'lab\',
        'Vulnix\',
        'NVIDIA Corporation\'
    )

    foreach ($prefix in $prefixExcludes) {
        if ($rel.StartsWith($prefix, [StringComparison]::OrdinalIgnoreCase)) {
            return $true
        }
    }

    if ($rel -match '(^|\\)(__pycache__|\.pytest_cache|\.mypy_cache|\.ruff_cache)(\\|$)') {
        return $true
    }

    if ($rel -match '\.(db-wal|db-shm|db-journal)$') {
        return $true
    }

    if ($rel -match '(^|\\)storage\\logs\\.*\.log$') {
        return $true
    }

    if ($rel -notmatch '\\' -and $rel -match '\.(docx|pptx|zip)$') {
        return $true
    }

    return $false
}

function New-ZipProjectPortable {
    param(
        [Parameter(Mandatory = $true)]
        [string]$ProjectRoot,

        [Parameter(Mandatory = $true)]
        [string]$DestinationPath,

        [string]$RootFolderName = ""
    )

    Initialize-ZipSupport

    $projectFull = [System.IO.Path]::GetFullPath($ProjectRoot).TrimEnd('\')
    if (-not (Test-Path -LiteralPath $projectFull)) {
        throw "Projeto nao encontrado: $projectFull"
    }

    if (-not $RootFolderName) {
        $RootFolderName = Split-Path -Leaf $projectFull
    }

    $destinationFull = [System.IO.Path]::GetFullPath($DestinationPath)
    $destinationDir = [System.IO.Path]::GetDirectoryName($destinationFull)
    New-Item -ItemType Directory -Path $destinationDir -Force | Out-Null

    if (Test-Path -LiteralPath $destinationFull) {
        Remove-Item -LiteralPath $destinationFull -Force
    }

    $substDrive = $null
    $scanRoot = $projectFull

    try {
        $usedLetters = (Get-PSDrive -PSProvider FileSystem -ErrorAction SilentlyContinue).Name
        $freeLetter = 'Z','Y','X','W','V','U','T','S' | Where-Object { $_ -notin $usedLetters } | Select-Object -First 1

        if ($freeLetter) {
            $prevEAP = $ErrorActionPreference
            $ErrorActionPreference = "Continue"
            subst "${freeLetter}:" $projectFull 2>&1 | Out-Null
            $ErrorActionPreference = $prevEAP

            if ($LASTEXITCODE -eq 0 -and (Test-Path -LiteralPath "${freeLetter}:\")) {
                $substDrive = $freeLetter
                $scanRoot = "${freeLetter}:\"
                Write-Host "[ZIP] Drive virtual ${freeLetter}: para caminhos longos."
            }
        }

        $stream = [System.IO.File]::Open($destinationFull, [System.IO.FileMode]::Create)
        $zip = New-Object System.IO.Compression.ZipArchive($stream, [System.IO.Compression.ZipArchiveMode]::Create, $false)

        try {
            $files = Get-ChildItem -LiteralPath $scanRoot -Recurse -File -Force -ErrorAction SilentlyContinue
            $total = @($files).Count
            $index = 0

            foreach ($file in $files) {
                $index++
                $relPath = $file.FullName.Substring($scanRoot.TrimEnd('\').Length + 1)
                if (Test-PortableZipExclude -RelativePath $relPath) {
                    continue
                }

                $entryName = "$RootFolderName/$($relPath -replace '\\', '/')"
                $entry = $zip.CreateEntry($entryName, [System.IO.Compression.CompressionLevel]::Fastest)
                $entryStream = $entry.Open()
                $fileStream = [System.IO.File]::OpenRead($file.FullName)
                try {
                    $fileStream.CopyTo($entryStream)
                } finally {
                    $fileStream.Dispose()
                    $entryStream.Dispose()
                }

                if ($index % 750 -eq 0) {
                    Write-Host "[ZIP] $index / $total arquivos..."
                }
            }

            $readme = @"
Vulnix — pacote portatil
========================

1. Extraia esta pasta em qualquer disco (ex.: C:\Vulnix).
2. Execute vulnix.bat na raiz.
3. Se faltar runtime, escolha [1] Preparar ferramentas.
4. Para abrir o app: [3] Abrir Vulnix completo.

Dados de demonstracao (alvos, varreduras e achados) estao em Backend\var\vulnix.db.
Motores e ferramentas ficam em Backend\Tools_bin e .build\tools.
Executaveis compilados do backend ficam em frontend\extras\backend.

Gerado em: $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')
"@
            $readmeEntry = $zip.CreateEntry("$RootFolderName/PACOTE-LEIA-ME.txt", [System.IO.Compression.CompressionLevel]::Fastest)
            $readmeStream = $readmeEntry.Open()
            $bytes = [System.Text.Encoding]::UTF8.GetBytes($readme)
            $readmeStream.Write($bytes, 0, $bytes.Length)
            $readmeStream.Dispose()
        } finally {
            $zip.Dispose()
            $stream.Dispose()
        }
    } finally {
        if ($substDrive) {
            $prevEAP = $ErrorActionPreference
            $ErrorActionPreference = "Continue"
            subst "${substDrive}:" /d 2>&1 | Out-Null
            $ErrorActionPreference = $prevEAP
        }
    }

    return $destinationFull
}
