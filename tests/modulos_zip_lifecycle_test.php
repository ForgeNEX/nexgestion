<?php

declare(strict_types=1);

$source = file_get_contents(__DIR__ . '/../src/Modulos/GestorModulos.php');
if ($source === false) {
    fwrite(STDERR, "No se pudo leer GestorModulos.php\n");
    exit(1);
}

$requiredSnippets = [
    '$zipOpened = false;',
    '$zipOpened = true;',
    '$zipOpened = false;',
    'if ($zipOpened) {',
    'inspeccionarPaqueteModuloExtraido',
    'diagnosticarContratoManifestModulo',
    'El ZIP contiene varios manifest.json',
    'views debe declarar al menos una vista.',
    "'/^[a-z0-9_]+\\.[a-z0-9_]+$/'",
    'CustomFieldService::deleteDefinitionsOwnedByModule',
    "'custom_fields_cleaned' => \$customFieldsCleaned",
];

foreach ($requiredSnippets as $snippet) {
    if (strpos($source, $snippet) === false) {
        fwrite(STDERR, "Falta el fragmento esperado: {$snippet}\n");
        exit(1);
    }
}

$functionStart = strpos($source, 'public function instalarModuloDesdeZipPath');
$functionEnd = strpos($source, 'public function desinstalarModulo', $functionStart ?: 0);
if ($functionStart === false || $functionEnd === false) {
    fwrite(STDERR, "No se pudo aislar instalarModuloDesdeZipPath()\n");
    exit(1);
}

$functionBody = substr($source, $functionStart, $functionEnd - $functionStart);
if ($functionBody === false) {
    fwrite(STDERR, "No se pudo extraer el cuerpo de instalarModuloDesdeZipPath()\n");
    exit(1);
}

$closeCalls = substr_count($functionBody, '$zip->close();');
if ($closeCalls < 1 || $closeCalls > 3) {
    fwrite(STDERR, "Número inesperado de cierres de ZIP en instalarModuloDesdeZipPath(): {$closeCalls}\n");
    exit(1);
}

if (strpos($functionBody, 'finally {' ) === false || strpos($functionBody, 'if ($zipOpened) {') === false) {
    fwrite(STDERR, "La protección del cierre en finally no está presente.\n");
    exit(1);
}

fwrite(STDOUT, "Modulos ZIP lifecycle assertions passed.\n");
