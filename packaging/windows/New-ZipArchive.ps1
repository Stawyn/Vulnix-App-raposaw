[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$SourceDirectory,

    [Parameter(Mandatory = $true)]
    [string]$DestinationPath,

    [switch]$IncludeRootDirectory
)

$ErrorActionPreference = "Stop"
. (Join-Path $PSScriptRoot "ArchiveHelpers.ps1")

New-ZipFromDirectory `
    -SourceDirectory $SourceDirectory `
    -DestinationPath $DestinationPath `
    -IncludeRootDirectory:$IncludeRootDirectory
