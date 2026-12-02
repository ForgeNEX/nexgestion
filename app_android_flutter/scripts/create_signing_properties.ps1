[CmdletBinding()]
param(
    [Parameter(Mandatory)]
    [string]$KeyAlias
)

$ErrorActionPreference = 'Stop'

if ([string]::IsNullOrWhiteSpace($KeyAlias)) {
    throw 'El alias de la llave no puede estar vacio.'
}

function ConvertTo-PlainText {
    param([Parameter(Mandatory)][Security.SecureString]$Value)

    $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($Value)
    try {
        return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer)
    } finally {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)
    }
}

$storePassword = Read-Host 'Contrasena del almacen de claves' -AsSecureString
$keyPassword = Read-Host 'Contrasena de la clave privada (Enter para usar la misma)' -AsSecureString
$storePlain = ConvertTo-PlainText -Value $storePassword
$keyPlain = ConvertTo-PlainText -Value $keyPassword

try {
    if ([string]::IsNullOrEmpty($storePlain)) {
        throw 'La contrasena del almacen de claves no puede estar vacia.'
    }
    if ([string]::IsNullOrEmpty($keyPlain)) {
        $keyPlain = $storePlain
    }

    $lines = @(
        "storePassword=$storePlain",
        "keyPassword=$keyPlain",
        "keyAlias=$KeyAlias",
        'storeFile=../AndroidKeys/forgenex.website.jks'
    )
    [System.IO.File]::WriteAllLines(
        'android/key.properties',
        $lines,
        [System.Text.UTF8Encoding]::new($false)
    )
} finally {
    $storePlain = $null
    $keyPlain = $null
}
