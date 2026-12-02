<?php
declare(strict_types=1);

$source = (string) file_get_contents(dirname(__DIR__) . '/src/Modulos/GestorModulos.php');
$action = (string) file_get_contents(dirname(__DIR__) . '/actions/modulos/install_zip.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$assert(str_contains($source, 'instalarModuloDesdeZipPath($tmpPath, true)') && str_contains($source, 'ModulePackageSignatureService::fromEnvironment()->verifyZip($zip)'), 'La subida externa exige atestación global antes de extraer el ZIP.');
$signaturePosition = strpos($source, 'verifyZip($zip)');
$extractPosition = strpos($source, '$zip->extractTo($extractPath)');
$assert($signaturePosition !== false && $extractPosition !== false && $signaturePosition < $extractPosition, 'La firma se verifica antes de escribir archivos extraídos.');
$assert(str_contains($action, 'instalarModuloDesdeZip($_FILES[\'module_zip\'])'), 'La pantalla de Módulos conserva la ruta de subida protegida.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "module_package_upload_guard_contract_test: OK\n";
