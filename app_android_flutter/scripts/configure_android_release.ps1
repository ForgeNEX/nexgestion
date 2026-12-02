[CmdletBinding()]
param(
    [Parameter(Mandatory)]
    [string]$ApplicationId,

    [Parameter(Mandatory)]
    [string]$ApplicationLabel,

    [ValidateRange(1, 999)]
    [int]$TargetSdk = 36,

    [ValidatePattern('^\d+\.\d+\.\d+$')]
    [string]$PlayBillingVersion = '8.0.0'
)

$ErrorActionPreference = 'Stop'

function Write-Utf8NoBom {
    param(
        [Parameter(Mandatory)]
        [string]$Path,

        [Parameter(Mandatory)]
        [string]$Content
    )

    [System.IO.File]::WriteAllText($Path, $Content, [System.Text.UTF8Encoding]::new($false))
}

function Update-Manifest {
    $path = 'android/app/src/main/AndroidManifest.xml'
    if (-not (Test-Path $path)) {
        throw "No existe el manifiesto Android: $path"
    }

    $content = [System.IO.File]::ReadAllText($path)
    foreach ($permission in @('android.permission.INTERNET', 'android.permission.CAMERA', 'android.permission.ACCESS_FINE_LOCATION', 'android.permission.ACCESS_COARSE_LOCATION', 'android.permission.POST_NOTIFICATIONS')) {
        if ($content -notmatch [regex]::Escape("android:name=`"$permission`"")) {
            $content = [regex]::Replace(
                $content,
                '<manifest\b[^>]*>',
                "`$0$([Environment]::NewLine)    <uses-permission android:name=`"$permission`" />",
                1
            )
        }
    }

    $label = [regex]::Escape($ApplicationLabel)
    if ($content -match 'android:label="[^"]*"') {
        $content = [regex]::Replace($content, 'android:label="[^"]*"', "android:label=`"$ApplicationLabel`"", 1)
    } elseif ($content -match '<application\b') {
        $content = [regex]::Replace($content, '<application\b', "<application android:label=`"$ApplicationLabel`"", 1)
    }

    # Limpia el callback OAuth de manifests generados por versiones anteriores.
    $content = [regex]::Replace(
        $content,
        '(?s)\s*<!-- NEXGESTION_GOOGLE_CALLBACK -->\s*<intent-filter>.*?</intent-filter>',
        ''
    )

    Write-Utf8NoBom -Path $path -Content $content
}

function Update-KotlinBuildFile {
    param([string]$Path)

    $content = [System.IO.File]::ReadAllText($Path)
    # Repara una salida de una versión previa del script que dejó un acento
    # grave literal delante del bloque plugins de Kotlin DSL.
    $content = $content.Replace(([string][char]96) + 'plugins {', 'plugins {')
    $content = [regex]::Replace(
        $content,
        '(?ms)(// NEXGESTION_RELEASE_SIGNING\s*\r?\n){2,}',
        '// NEXGESTION_RELEASE_SIGNING' + [Environment]::NewLine
    )
    if ($content -notmatch 'com\.google\.gms\.google-services') {
        $content = [regex]::Replace($content, '(?s)(plugins\s*\{)', '$1' + [Environment]::NewLine + '    id("com.google.gms.google-services")', 1)
    }
    if ($content -notmatch '(?m)^import java\.util\.Properties\s*$') {
        $content = "import java.io.FileInputStream`nimport java.util.Properties`n`n$content"
    }
    $properties = @'

// NEXGESTION_RELEASE_SIGNING
val nexKeystoreProperties = Properties()
val nexKeystorePropertiesFile = rootProject.file("key.properties")
if (!nexKeystorePropertiesFile.exists()) {
    error("No existe android/key.properties para firmar el release.")
}
nexKeystoreProperties.load(FileInputStream(nexKeystorePropertiesFile))

fun nexKeystoreValue(name: String): String =
    nexKeystoreProperties.getProperty(name)?.takeIf { it.isNotBlank() }
        ?: error("Falta la propiedad '$name' en android/key.properties.")
'@ + [Environment]::NewLine
    if ($content -notmatch 'NEXGESTION_RELEASE_SIGNING') {
        $content = [regex]::Replace($content, '(?s)(plugins\s*\{.*?\}\s*)', "`$1$properties", 1)

        $signingConfig = @'

    if (nexKeystorePropertiesFile.exists()) {
        signingConfigs {
            create("release") {
                keyAlias = nexKeystoreValue("keyAlias")
                keyPassword = nexKeystoreValue("keyPassword")
                storeFile = rootProject.file(nexKeystoreValue("storeFile"))
                storePassword = nexKeystoreValue("storePassword")
            }
        }
    }

'@ + [Environment]::NewLine
        $content = [regex]::Replace($content, '(?m)^    buildTypes\s*\{', "$signingConfig    buildTypes {", 1)
    }

    $content = $content.Replace('java.util.Properties()', 'Properties()')
    $content = $content.Replace('java.io.FileInputStream(', 'FileInputStream(')
    $content = $content.Replace('}android {', "}`n`nandroid {")
    $content = [regex]::Replace(
        $content,
        '(?s)val nexKeystoreProperties = Properties\(\)\s*val nexKeystorePropertiesFile = rootProject\.file\("key\.properties"\)\s*if \(nexKeystorePropertiesFile\.exists\(\)\) \{\s*nexKeystoreProperties\.load\(FileInputStream\(nexKeystorePropertiesFile\)\)\s*\}',
        $properties.Trim(),
        1
    )
    $content = $content.Replace('nexKeystoreProperties["keyAlias"] as String', 'nexKeystoreValue("keyAlias")')
    $content = $content.Replace('nexKeystoreProperties["keyPassword"] as String', 'nexKeystoreValue("keyPassword")')
    $content = $content.Replace('nexKeystoreProperties["storeFile"] as String', 'nexKeystoreValue("storeFile")')
    $content = $content.Replace('nexKeystoreProperties["storePassword"] as String', 'nexKeystoreValue("storePassword")')

    $content = [regex]::Replace($content, '(?m)^\s*namespace\s*=\s*"[^"]*"', "    namespace = `"$ApplicationId`"", 1)
    $content = [regex]::Replace($content, '(?m)^\s*applicationId\s*=\s*"[^"]*"', "        applicationId = `"$ApplicationId`"", 1)
    $content = [regex]::Replace(
        $content,
        'signingConfig\s*=\s*signingConfigs\.getByName\("debug"\)',
        'signingConfig = if (nexKeystorePropertiesFile.exists()) signingConfigs.getByName("release") else signingConfigs.getByName("debug")',
        1
    )
    $content = Set-KotlinAndroidCompliance -Content $content
    $content = Set-KotlinBillingDependency -Content $content
    if ($content -notmatch "(?m)^\s*compileSdk\s*=\s*$TargetSdk\s*$" -or $content -notmatch "(?m)^\s*targetSdk\s*=\s*$TargetSdk\s*$" -or $content -notmatch [regex]::Escape("com.android.billingclient:billing:$PlayBillingVersion")) {
        throw "No se pudieron aplicar los requisitos de Google Play en $Path."
    }
    Write-Utf8NoBom -Path $Path -Content $content
}

function Update-GroovyBuildFile {
    param([string]$Path)

    $content = [System.IO.File]::ReadAllText($Path)
    if ($content -notmatch 'com\.google\.gms\.google-services') {
        $content = [regex]::Replace($content, '(?s)(plugins\s*\{)', "`$1`n    id 'com.google.gms.google-services'", 1)
    }
    if ($content -notmatch 'NEXGESTION_RELEASE_SIGNING') {
        $properties = @'

// NEXGESTION_RELEASE_SIGNING
def nexKeystoreProperties = new Properties()
def nexKeystorePropertiesFile = rootProject.file('key.properties')
if (nexKeystorePropertiesFile.exists()) {
    nexKeystoreProperties.load(new FileInputStream(nexKeystorePropertiesFile))
}
'@
        $content = [regex]::Replace($content, '(?s)(plugins\s*\{.*?\}\s*)', "`$1$properties", 1)

        $signingConfig = @'

    if (nexKeystorePropertiesFile.exists()) {
        signingConfigs {
            release {
                keyAlias nexKeystoreProperties['keyAlias']
                keyPassword nexKeystoreProperties['keyPassword']
                storeFile rootProject.file(nexKeystoreProperties['storeFile'])
                storePassword nexKeystoreProperties['storePassword']
            }
        }
    }

'@
        $content = [regex]::Replace($content, '(?m)^    buildTypes\s*\{', "$signingConfig    buildTypes {", 1)
    }

    $namespacePattern = @'
(?m)^\s*namespace\s+['"][^'"]*['"]
'@
    $applicationIdPattern = @'
(?m)^\s*applicationId\s+['"][^'"]*['"]
'@
    $content = [regex]::Replace($content, $namespacePattern, "        namespace '$ApplicationId'", 1)
    $content = [regex]::Replace($content, $applicationIdPattern, "            applicationId '$ApplicationId'", 1)
    $content = [regex]::Replace(
        $content,
        'signingConfig\s+signingConfigs\.debug',
        'signingConfig nexKeystorePropertiesFile.exists() ? signingConfigs.release : signingConfigs.debug',
        1
    )
    $content = Set-GroovyAndroidCompliance -Content $content
    $content = Set-GroovyBillingDependency -Content $content
    if ($content -notmatch "(?m)^\s*compileSdk\s+$TargetSdk\s*$" -or $content -notmatch "(?m)^\s*targetSdk\s+$TargetSdk\s*$" -or $content -notmatch [regex]::Escape("com.android.billingclient:billing:$PlayBillingVersion")) {
        throw "No se pudieron aplicar los requisitos de Google Play en $Path."
    }
    Write-Utf8NoBom -Path $Path -Content $content
}

function Set-KotlinAndroidCompliance {
    param([Parameter(Mandatory)][string]$Content)

    $compilePattern = '(?m)^\s*compileSdk\s*=\s*[^\r\n]+'
    $targetPattern = '(?m)^\s*targetSdk\s*=\s*[^\r\n]+'
    if ($Content -match $compilePattern) {
        $Content = [regex]::Replace($Content, $compilePattern, "    compileSdk = $TargetSdk", 1)
    } else {
        $Content = [regex]::Replace($Content, '(?m)^android\s*\{', "`$0`n    compileSdk = $TargetSdk", 1)
    }
    if ($Content -match $targetPattern) {
        return [regex]::Replace($Content, $targetPattern, "        targetSdk = $TargetSdk", 1)
    }
    return [regex]::Replace($Content, '(?m)^\s*defaultConfig\s*\{', "`$0`n        targetSdk = $TargetSdk", 1)
}

function Set-GroovyAndroidCompliance {
    param([Parameter(Mandatory)][string]$Content)

    $compilePattern = '(?m)^\s*compileSdk(?:Version)?\s*(?:=)?\s*[^\r\n]+'
    $targetPattern = '(?m)^\s*targetSdk(?:Version)?\s*(?:=)?\s*[^\r\n]+'
    if ($Content -match $compilePattern) {
        $Content = [regex]::Replace($Content, $compilePattern, "        compileSdk $TargetSdk", 1)
    } else {
        $Content = [regex]::Replace($Content, '(?m)^android\s*\{', "`$0`n        compileSdk $TargetSdk", 1)
    }
    if ($Content -match $targetPattern) {
        return [regex]::Replace($Content, $targetPattern, "            targetSdk $TargetSdk", 1)
    }
    return [regex]::Replace($Content, '(?m)^\s*defaultConfig\s*\{', "`$0`n            targetSdk $TargetSdk", 1)
}

function Set-KotlinBillingDependency {
    param([Parameter(Mandatory)][string]$Content)

    $dependency = "    // NEXGESTION_PLAY_COMPLIANCE`n    implementation(`"com.android.billingclient:billing:$PlayBillingVersion`")"
    $markerPattern = '(?ms)^\s*// NEXGESTION_PLAY_COMPLIANCE\s*\r?\n\s*implementation\("com\.android\.billingclient:billing:[^"]+"\)'
    if ($Content -match $markerPattern) {
        return [regex]::Replace($Content, $markerPattern, $dependency, 1)
    }
    if ($Content -match '(?m)^dependencies\s*\{') {
        return [regex]::Replace($Content, '(?m)^dependencies\s*\{', "`$0`n$dependency", 1)
    }
    return "$Content`n`ndependencies {`n$dependency`n}`n"
}

function Set-GroovyBillingDependency {
    param([Parameter(Mandatory)][string]$Content)

    $dependency = "        // NEXGESTION_PLAY_COMPLIANCE`n        implementation 'com.android.billingclient:billing:$PlayBillingVersion'"
    $markerPattern = '(?ms)^\s*// NEXGESTION_PLAY_COMPLIANCE\s*\r?\n\s*implementation\s+[''"]com\.android\.billingclient:billing:[^''"]+[''"]'
    if ($Content -match $markerPattern) {
        return [regex]::Replace($Content, $markerPattern, $dependency, 1)
    }
    if ($Content -match '(?m)^dependencies\s*\{') {
        return [regex]::Replace($Content, '(?m)^dependencies\s*\{', "`$0`n$dependency", 1)
    }
    return "$Content`n`ndependencies {`n$dependency`n}`n"
}

function Update-MainActivityPackage {
    Get-ChildItem -Path 'android/app/src/main' -Recurse -Include 'MainActivity.kt', 'MainActivity.java' -File | ForEach-Object {
        $content = [System.IO.File]::ReadAllText($_.FullName)
        $content = [regex]::Replace($content, '(?m)^package\s+[^\r\n]+', "package $ApplicationId", 1)
        Write-Utf8NoBom -Path $_.FullName -Content $content
    }
}

function Update-FirebasePlugin {
    foreach ($path in @('android/settings.gradle.kts', 'android/settings.gradle')) {
        if (-not (Test-Path $path)) { continue }
        $content = [System.IO.File]::ReadAllText($path)
        if ($content -match 'com\.google\.gms\.google-services') { continue }
        if ($path.EndsWith('.kts')) {
            $plugin = '    id("com.google.gms.google-services") version "4.4.2" apply false'
        } else {
            $plugin = "    id 'com.google.gms.google-services' version '4.4.2' apply false"
        }
        $match = [regex]::Match($content, '(?s)plugins\s*\{.*?\}')
        if (-not $match.Success) { throw "No se encontro el bloque plugins de $path para Firebase." }
        $replacement = $match.Value.Substring(0, $match.Value.LastIndexOf('}')) + "`n$plugin`n}"
        Write-Utf8NoBom -Path $path -Content ($content.Substring(0, $match.Index) + $replacement + $content.Substring($match.Index + $match.Length))
    }
}

Update-Manifest
Update-FirebasePlugin

if (Test-Path 'android/app/build.gradle.kts') {
    Update-KotlinBuildFile -Path 'android/app/build.gradle.kts'
} elseif (Test-Path 'android/app/build.gradle') {
    Update-GroovyBuildFile -Path 'android/app/build.gradle'
} else {
    throw 'No se encontro el archivo Gradle del modulo app.'
}

Update-MainActivityPackage
