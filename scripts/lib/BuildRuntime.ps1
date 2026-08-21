# Funcoes compartilhadas para representar o cache de build em um unico ZIP.
# Este arquivo nao executa nenhuma acao sozinho; e carregado pelos scripts de CLI.

function Initialize-VulnixBuildRuntimeZipSupport {
    if (-not ("System.IO.Compression.ZipArchive" -as [type])) {
        Add-Type -AssemblyName System.IO.Compression
    }

    if (-not ("System.IO.Compression.ZipFile" -as [type])) {
        Add-Type -AssemblyName System.IO.Compression.FileSystem
    }
}

function Get-VulnixBuildRuntimePaths {
    param(
        [Parameter(Mandatory = $true)]
        [string]$ProjectRoot
    )

    $rootFull = [System.IO.Path]::GetFullPath($ProjectRoot.Trim('"'))
    [pscustomobject]@{
        ProjectRoot = $rootFull
        BuildDir    = Join-Path $rootFull '.build'
        BundlePath  = Join-Path $rootFull '.build-runtime.zip'
    }
}

function Get-VulnixBuildRuntimeRequiredPaths {
    @(
        'tools\php\php.exe',
        'tools\node\node.exe',
        'tools\node\npm.cmd',
        'tools\python\python.exe',
        'tools\composer\composer.phar'
    )
}

function Get-VulnixBuildRuntimeStatus {
    param(
        [Parameter(Mandatory = $true)]
        [string]$ProjectRoot
    )

    $paths = Get-VulnixBuildRuntimePaths -ProjectRoot $ProjectRoot
    $missing = New-Object System.Collections.Generic.List[string]

    foreach ($relativePath in (Get-VulnixBuildRuntimeRequiredPaths)) {
        $candidate = Join-Path $paths.BuildDir $relativePath
        if (-not (Test-Path -LiteralPath $candidate -PathType Leaf)) {
            [void]$missing.Add($relativePath)
        }
    }

    $playwrightPath = Join-Path $paths.BuildDir 'playwright-browsers'
    [pscustomobject]@{
        BuildDirectoryExists = Test-Path -LiteralPath $paths.BuildDir -PathType Container
        CoreReady             = ($missing.Count -eq 0)
        PlaywrightReady       = Test-Path -LiteralPath $playwrightPath -PathType Container
        Missing               = @($missing.ToArray())
        BuildDir              = $paths.BuildDir
    }
}

function Test-VulnixBuildRuntimeExcludedPath {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RelativePath
    )

    $normalized = $RelativePath.Replace('/', '\').TrimStart('\')

    # Downloads, logs e caches sao regeneraveis e podem voltar a ocupar centenas
    # de megabytes sem melhorar a execucao do programa.
    $excludedPrefixes = @(
        'tools\downloads\',
        'tools\downloads',
        'logs\',
        'composer-cache\',
        'npm-cache\',
        'pip-cache\',
        'backend\'
    )

    foreach ($prefix in $excludedPrefixes) {
        if ($normalized.StartsWith($prefix, [System.StringComparison]::OrdinalIgnoreCase)) {
            return $true
        }
    }

    return $false
}

function Get-VulnixBuildRuntimeFiles {
    param(
        [Parameter(Mandatory = $true)]
        [string]$ProjectRoot,

        [switch]$CoreOnly
    )

    $paths = Get-VulnixBuildRuntimePaths -ProjectRoot $ProjectRoot
    $buildFull = $paths.BuildDir.TrimEnd('\')
    $includedRoots = @('tools')
    $includesPlaywright = $false

    if (-not $CoreOnly) {
        $playwrightRoot = Join-Path $paths.BuildDir 'playwright-browsers'
        if (Test-Path -LiteralPath $playwrightRoot -PathType Container) {
            $includedRoots += 'playwright-browsers'
            $includesPlaywright = $true
        }
    }

    $files = New-Object System.Collections.Generic.List[object]
    foreach ($includedRoot in $includedRoots) {
        $sourceRoot = Join-Path $paths.BuildDir $includedRoot
        if (-not (Test-Path -LiteralPath $sourceRoot -PathType Container)) {
            continue
        }

        $sourceFiles = @(Get-ChildItem -LiteralPath $sourceRoot -Recurse -File -Force -ErrorAction Stop)
        foreach ($file in $sourceFiles) {
            $relativePath = $file.FullName.Substring($buildFull.Length).TrimStart('\')
            if (Test-VulnixBuildRuntimeExcludedPath -RelativePath $relativePath) {
                continue
            }
            [void]$files.Add($file)
        }
    }

    [pscustomobject]@{
        Files             = @($files.ToArray())
        IncludedRoots     = @($includedRoots)
        IncludesPlaywright = $includesPlaywright
        Profile           = if ($includesPlaywright) { 'full' } else { 'core' }
    }
}

function Get-VulnixBuildRuntimeBundleStatus {
    param(
        [Parameter(Mandatory = $true)]
        [string]$ProjectRoot,

        [string]$BundlePath = ''
    )

    Initialize-VulnixBuildRuntimeZipSupport
    $paths = Get-VulnixBuildRuntimePaths -ProjectRoot $ProjectRoot
    $bundleFull = if ([string]::IsNullOrWhiteSpace($BundlePath)) {
        $paths.BundlePath
    } else {
        [System.IO.Path]::GetFullPath($BundlePath.Trim('"'))
    }

    if (-not (Test-Path -LiteralPath $bundleFull -PathType Leaf)) {
        return [pscustomobject]@{
            Exists         = $false
            Valid          = $false
            BundlePath     = $bundleFull
            SizeBytes      = 0L
            SizeMb         = 0
            EntryCount     = 0
            Manifest       = $null
            MissingEntries = @()
            Error          = ''
        }
    }

    $zip = $null
    try {
        $zip = [System.IO.Compression.ZipFile]::OpenRead($bundleFull)
        $manifestEntry = $zip.GetEntry('runtime-manifest.json')
        if (-not $manifestEntry) {
            throw 'runtime-manifest.json nao esta presente no arquivo.'
        }

        $stream = $manifestEntry.Open()
        $reader = New-Object System.IO.StreamReader($stream, [System.Text.Encoding]::UTF8)
        try {
            $manifest = $reader.ReadToEnd() | ConvertFrom-Json
        } finally {
            $reader.Dispose()
            $stream.Dispose()
        }

        if ($manifest.kind -ne 'vulnix-build-runtime' -or [int]$manifest.schema_version -ne 1) {
            throw 'manifesto de runtime desconhecido ou incompatível.'
        }

        $missingEntries = New-Object System.Collections.Generic.List[string]
        foreach ($relativePath in @($manifest.required_paths)) {
            $entryName = 'runtime/' + ([string]$relativePath).Replace('\', '/')
            if (-not $zip.GetEntry($entryName)) {
                [void]$missingEntries.Add($entryName)
            }
        }

        $valid = ($missingEntries.Count -eq 0)
        $errorMessage = if ($valid) { '' } else { 'faltam arquivos obrigatorios no arquivo.' }
        $item = Get-Item -LiteralPath $bundleFull
        return [pscustomobject]@{
            Exists         = $true
            Valid          = $valid
            BundlePath     = $bundleFull
            SizeBytes      = [int64]$item.Length
            SizeMb         = [math]::Round($item.Length / 1MB, 1)
            EntryCount     = @($zip.Entries).Count
            Manifest       = $manifest
            MissingEntries = @($missingEntries.ToArray())
            Error          = $errorMessage
        }
    } catch {
        return [pscustomobject]@{
            Exists         = $true
            Valid          = $false
            BundlePath     = $bundleFull
            SizeBytes      = if (Test-Path -LiteralPath $bundleFull) { [int64](Get-Item -LiteralPath $bundleFull).Length } else { 0L }
            SizeMb         = if (Test-Path -LiteralPath $bundleFull) { [math]::Round((Get-Item -LiteralPath $bundleFull).Length / 1MB, 1) } else { 0 }
            EntryCount     = 0
            Manifest       = $null
            MissingEntries = @()
            Error          = $_.Exception.Message
        }
    } finally {
        if ($zip) {
            $zip.Dispose()
        }
    }
}

function Add-VulnixBuildRuntimeTextEntry {
    param(
        [Parameter(Mandatory = $true)]
        [System.IO.Compression.ZipArchive]$Zip,

        [Parameter(Mandatory = $true)]
        [string]$EntryName,

        [Parameter(Mandatory = $true)]
        [string]$Text
    )

    $entry = $Zip.CreateEntry($EntryName, [System.IO.Compression.CompressionLevel]::Fastest)
    $stream = $entry.Open()
    try {
        $bytes = [System.Text.Encoding]::UTF8.GetBytes($Text)
        $stream.Write($bytes, 0, $bytes.Length)
    } finally {
        $stream.Dispose()
    }
}

function Add-VulnixBuildRuntimeFileEntry {
    param(
        [Parameter(Mandatory = $true)]
        [System.IO.Compression.ZipArchive]$Zip,

        [Parameter(Mandatory = $true)]
        [System.IO.FileInfo]$File,

        [Parameter(Mandatory = $true)]
        [string]$BuildDir
    )

    $relativePath = $File.FullName.Substring($BuildDir.TrimEnd('\').Length).TrimStart('\')
    $entryName = 'runtime/' + $relativePath.Replace('\', '/')
    $entry = $Zip.CreateEntry($entryName, [System.IO.Compression.CompressionLevel]::Fastest)
    $sourceStream = [System.IO.File]::OpenRead($File.FullName)
    $targetStream = $entry.Open()
    try {
        $sourceStream.CopyTo($targetStream)
    } finally {
        $targetStream.Dispose()
        $sourceStream.Dispose()
    }
}

function New-VulnixBuildRuntimeBundle {
    param(
        [Parameter(Mandatory = $true)]
        [string]$ProjectRoot,

        [string]$BundlePath = '',

        [switch]$CoreOnly,

        [switch]$Force
    )

    Initialize-VulnixBuildRuntimeZipSupport
    $paths = Get-VulnixBuildRuntimePaths -ProjectRoot $ProjectRoot
    $status = Get-VulnixBuildRuntimeStatus -ProjectRoot $ProjectRoot
    if (-not $status.CoreReady) {
        throw "O runtime de build esta incompleto. Faltam: $($status.Missing -join ', ')"
    }

    $fileSet = Get-VulnixBuildRuntimeFiles -ProjectRoot $ProjectRoot -CoreOnly:$CoreOnly
    if ($fileSet.Files.Count -eq 0) {
        throw 'Nenhum arquivo funcional foi encontrado para compactar.'
    }

    $bundleFull = if ([string]::IsNullOrWhiteSpace($BundlePath)) {
        $paths.BundlePath
    } else {
        [System.IO.Path]::GetFullPath($BundlePath.Trim('"'))
    }
    $bundleParent = Split-Path -Parent $bundleFull
    New-Item -ItemType Directory -Path $bundleParent -Force | Out-Null

    if ((Test-Path -LiteralPath $bundleFull -PathType Leaf) -and -not $Force) {
        throw "O arquivo ja existe: $bundleFull. Use -Force para substituir."
    }

    $totalBytes = [int64]0
    foreach ($file in $fileSet.Files) {
        $totalBytes += [int64]$file.Length
    }

    $manifest = [ordered]@{
        schema_version      = 1
        kind                = 'vulnix-build-runtime'
        created_at          = (Get-Date).ToString('o')
        source_directory    = '.build'
        profile             = $fileSet.Profile
        included_roots      = @($fileSet.IncludedRoots)
        includes_playwright = [bool]$fileSet.IncludesPlaywright
        excluded_roots      = @(
            'tools/downloads',
            'logs',
            'composer-cache',
            'npm-cache',
            'pip-cache',
            'backend'
        )
        required_paths      = @(Get-VulnixBuildRuntimeRequiredPaths)
        file_count          = [int]$fileSet.Files.Count
        content_bytes       = $totalBytes
    }

    $partialPath = "$bundleFull.partial-$([guid]::NewGuid().ToString('N'))"
    $stream = $null
    $zip = $null
    try {
        $stream = [System.IO.File]::Open($partialPath, [System.IO.FileMode]::Create, [System.IO.FileAccess]::Write, [System.IO.FileShare]::None)
        $zip = New-Object System.IO.Compression.ZipArchive($stream, [System.IO.Compression.ZipArchiveMode]::Create, $false)
        $manifestJson = ($manifest | ConvertTo-Json -Depth 6)
        Add-VulnixBuildRuntimeTextEntry -Zip $zip -EntryName 'runtime-manifest.json' -Text $manifestJson

        $index = 0
        foreach ($file in $fileSet.Files) {
            $index++
            Add-VulnixBuildRuntimeFileEntry -Zip $zip -File $file -BuildDir $paths.BuildDir
            if ($index % 500 -eq 0) {
                Write-Host "[ZIP] $index / $($fileSet.Files.Count) arquivos..."
            }
        }
    } finally {
        if ($zip) {
            $zip.Dispose()
        }
        if ($stream) {
            $stream.Dispose()
        }
    }

    if (Test-Path -LiteralPath $bundleFull -PathType Leaf) {
        Remove-Item -LiteralPath $bundleFull -Force
    }
    Move-Item -LiteralPath $partialPath -Destination $bundleFull -Force

    $bundleStatus = Get-VulnixBuildRuntimeBundleStatus -ProjectRoot $ProjectRoot -BundlePath $bundleFull
    if (-not $bundleStatus.Valid) {
        throw "O arquivo foi criado, mas falhou na validacao: $($bundleStatus.Error)"
    }

    [pscustomobject]@{
        BundlePath = $bundleFull
        Profile    = $fileSet.Profile
        FileCount  = $fileSet.Files.Count
        ContentMb  = [math]::Round($totalBytes / 1MB, 1)
        BundleMb   = $bundleStatus.SizeMb
    }
}

function Restore-VulnixBuildRuntimeBundle {
    param(
        [Parameter(Mandatory = $true)]
        [string]$ProjectRoot,

        [string]$BundlePath = '',

        [switch]$IfMissing,

        [switch]$Force,

        [switch]$Quiet
    )

    Initialize-VulnixBuildRuntimeZipSupport
    $paths = Get-VulnixBuildRuntimePaths -ProjectRoot $ProjectRoot
    $bundleFull = if ([string]::IsNullOrWhiteSpace($BundlePath)) {
        $paths.BundlePath
    } else {
        [System.IO.Path]::GetFullPath($BundlePath.Trim('"'))
    }
    $currentStatus = Get-VulnixBuildRuntimeStatus -ProjectRoot $ProjectRoot

    if ($currentStatus.CoreReady -and -not $Force) {
        return [pscustomobject]@{
            Restored = $false
            Skipped  = $true
            Reason   = 'current-runtime-ready'
            BundlePath = $bundleFull
        }
    }

    if (-not (Test-Path -LiteralPath $bundleFull -PathType Leaf)) {
        if (-not $Quiet) {
            Write-Host "[INFO] Runtime compacto nao encontrado: $bundleFull"
        }
        return [pscustomobject]@{
            Restored = $false
            Skipped  = $true
            Reason   = 'bundle-missing'
            BundlePath = $bundleFull
        }
    }

    $bundleStatus = Get-VulnixBuildRuntimeBundleStatus -ProjectRoot $ProjectRoot -BundlePath $bundleFull
    if (-not $bundleStatus.Valid) {
        if ($IfMissing) {
            if (-not $Quiet) {
                Write-Host "[WARN] Runtime compacto invalido; o bootstrap continuara com downloads. $($bundleStatus.Error)"
            }
            return [pscustomobject]@{
                Restored = $false
                Skipped  = $true
                Reason   = 'bundle-invalid'
                BundlePath = $bundleFull
            }
        }
        throw "Runtime compacto invalido: $($bundleStatus.Error)"
    }

    $stagePath = Join-Path $paths.ProjectRoot ('.build.restore-' + [guid]::NewGuid().ToString('N'))
    $stageBuildPath = Join-Path $stagePath '.build'
    $stageFull = [System.IO.Path]::GetFullPath($stageBuildPath).TrimEnd('\') + '\'
    $zip = $null
    try {
        New-Item -ItemType Directory -Path $stageBuildPath -Force | Out-Null
        $zip = [System.IO.Compression.ZipFile]::OpenRead($bundleFull)

        foreach ($entry in $zip.Entries) {
            if (-not $entry.FullName.StartsWith('runtime/', [System.StringComparison]::OrdinalIgnoreCase)) {
                continue
            }
            if ($entry.FullName.EndsWith('/')) {
                continue
            }

            $relativePath = $entry.FullName.Substring('runtime/'.Length).Replace('/', '\')
            $targetFull = [System.IO.Path]::GetFullPath((Join-Path $stageBuildPath $relativePath))
            if (-not $targetFull.StartsWith($stageFull, [System.StringComparison]::OrdinalIgnoreCase)) {
                throw "Entrada insegura no runtime compacto: $($entry.FullName)"
            }

            $parent = Split-Path -Parent $targetFull
            New-Item -ItemType Directory -Path $parent -Force | Out-Null
            $sourceStream = $entry.Open()
            $targetStream = [System.IO.File]::Open($targetFull, [System.IO.FileMode]::Create, [System.IO.FileAccess]::Write, [System.IO.FileShare]::None)
            try {
                $sourceStream.CopyTo($targetStream)
            } finally {
                $targetStream.Dispose()
                $sourceStream.Dispose()
            }
        }
    } finally {
        if ($zip) {
            $zip.Dispose()
        }
    }

    $stagedStatus = Get-VulnixBuildRuntimeStatus -ProjectRoot $stagePath
    if (-not $stagedStatus.CoreReady) {
        if (Test-Path -LiteralPath $stagePath) {
            Remove-Item -LiteralPath $stagePath -Recurse -Force -ErrorAction SilentlyContinue
        }
        throw "A restauracao terminou incompleta. Faltam: $($stagedStatus.Missing -join ', ')"
    }

    try {
        if (Test-Path -LiteralPath $paths.BuildDir) {
            if (Get-Command Remove-DirectoryResilient -ErrorAction SilentlyContinue) {
                Remove-DirectoryResilient -Path $paths.BuildDir
            } else {
                Remove-Item -LiteralPath $paths.BuildDir -Recurse -Force
            }
        }
        Move-Item -LiteralPath $stageBuildPath -Destination $paths.BuildDir -Force
        if (Test-Path -LiteralPath $stagePath) {
            Remove-Item -LiteralPath $stagePath -Recurse -Force -ErrorAction SilentlyContinue
        }
    } catch {
        if (Test-Path -LiteralPath $stagePath) {
            Remove-Item -LiteralPath $stagePath -Recurse -Force -ErrorAction SilentlyContinue
        }
        throw
    }

    if (-not $Quiet) {
        Write-Host "[OK] Runtime compacto restaurado em $($paths.BuildDir)"
    }

    [pscustomobject]@{
        Restored   = $true
        Skipped    = $false
        Reason     = 'restored'
        BundlePath = $bundleFull
        Profile    = [string]$bundleStatus.Manifest.profile
        SizeMb     = $bundleStatus.SizeMb
    }
}
