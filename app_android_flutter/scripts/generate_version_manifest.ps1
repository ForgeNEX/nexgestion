param(
    [Parameter(Mandatory = $true)]
    [string]$TemplatePath,
    [Parameter(Mandatory = $true)]
    [string]$OutputPath,
    [Parameter(Mandatory = $true)]
    [string]$VersionName,
    [Parameter(Mandatory = $true)]
    [int]$BuildNumber,
    [Parameter(Mandatory = $true)]
    [ValidateSet('android', 'ios', 'windows', 'macos', 'linux')]
    [string]$Platform
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

if ($BuildNumber -le 0) {
    throw 'El codigo de version debe ser un entero positivo.'
}

if ($VersionName -notmatch '^\d+\.\d+$') {
    throw 'La version visible debe seguir el formato 28.0.'
}

if (-not (Test-Path -LiteralPath $TemplatePath -PathType Leaf)) {
    throw "No se encontro la plantilla del manifiesto: $TemplatePath"
}

function Replace-VersionPlaceholder {
    param([AllowNull()][object]$Value)

    if ($null -eq $Value) {
        return $null
    }

    if ($Value -is [string]) {
        $result = $Value.Replace('__VERSION__', $VersionName)
        if ($previousVersion -and $previousVersion -ne $VersionName) {
            $result = $result.Replace($previousVersion, $VersionName)
        }
        return $result
    }

    if ($Value -is [System.Collections.IList]) {
        for ($index = 0; $index -lt $Value.Count; $index++) {
            $Value[$index] = Replace-VersionPlaceholder $Value[$index]
        }
        return $Value
    }

    foreach ($property in $Value.PSObject.Properties) {
        $property.Value = Replace-VersionPlaceholder $property.Value
    }
    return $Value
}

$manifest = Get-Content -LiteralPath $TemplatePath -Raw | ConvertFrom-Json
$platformProperty = $manifest.PSObject.Properties[$Platform]
if ($null -eq $platformProperty -or $null -eq $platformProperty.Value) {
    $platformBlock = [pscustomobject]@{}
    $manifest | Add-Member -NotePropertyName $Platform -NotePropertyValue $platformBlock
} else {
    $platformBlock = $platformProperty.Value
}

$previousVersion = ''
if ($platformBlock.PSObject.Properties.Name -contains 'version') {
    $previousVersion = [string]$platformBlock.version
}
$platformBlock = Replace-VersionPlaceholder $platformBlock
$platformBlock.version = $VersionName
$platformBlock.build = $BuildNumber
if (-not ($platformBlock.PSObject.Properties.Name -contains 'minimum_build')) {
    $platformBlock | Add-Member -NotePropertyName minimum_build -NotePropertyValue ([int]$manifest.minimum_build)
}

$rootBuild = 0
$parsedRootBuild = 0
if ([int]::TryParse([string]$manifest.build, [ref]$parsedRootBuild)) {
    $rootBuild = $parsedRootBuild
}
if ($BuildNumber -ge $rootBuild) {
    $manifest.version = $VersionName
    $manifest.build = $BuildNumber
}
$manifest.published_at = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')

$outputDirectory = Split-Path -Parent $OutputPath
if ($outputDirectory -and -not (Test-Path -LiteralPath $outputDirectory)) {
    New-Item -ItemType Directory -Path $outputDirectory -Force | Out-Null
}

$json = $manifest | ConvertTo-Json -Depth 10
$utf8WithoutBom = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText($OutputPath, $json, $utf8WithoutBom)
Write-Output "[OK] Manifest generado: $OutputPath"
