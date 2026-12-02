param(
    [string]$ManifestPath = 'nexgestion-version.json',
    [string]$FallbackManifestPath = 'nexgestion-version.json.example',
    [ValidateSet('android', 'ios', 'windows', 'macos', 'linux')]
    [string]$Platform = 'android'
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$sourcePath = $ManifestPath
if (-not (Test-Path -LiteralPath $sourcePath -PathType Leaf)) {
    $sourcePath = $FallbackManifestPath
}

if (-not (Test-Path -LiteralPath $sourcePath -PathType Leaf)) {
    Write-Output '28.0 28'
    exit 0
}

$manifest = Get-Content -LiteralPath $sourcePath -Raw | ConvertFrom-Json
$platformProperty = $manifest.PSObject.Properties[$Platform]
$platformManifest = $null
if ($null -ne $platformProperty) {
    $platformManifest = $platformProperty.Value
}

$versionValue = [string]$manifest.version
$buildValue = [string]$manifest.build
if ($null -ne $platformManifest) {
    if ($platformManifest.PSObject.Properties.Name -contains 'version') {
        $versionValue = [string]$platformManifest.version
    }
    if ($platformManifest.PSObject.Properties.Name -contains 'build') {
        $buildValue = [string]$platformManifest.build
    }
}

$lastBuild = 0
$parsedBuild = 0
if ([int]::TryParse($buildValue, [ref]$parsedBuild)) {
    $lastBuild = $parsedBuild
}

$lastMajor = 27
$versionMatch = [regex]::Match($versionValue, '^(\d+)')
if ($versionMatch.Success) {
    $lastMajor = [int]$versionMatch.Groups[1].Value
}

$nextBuild = $lastBuild + 1
if ($nextBuild -le 0) {
    $nextBuild = $lastMajor + 1
}

Write-Output "$($lastMajor + 1).0 $nextBuild"
