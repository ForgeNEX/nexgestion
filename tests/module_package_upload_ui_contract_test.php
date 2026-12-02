<?php
declare(strict_types=1);

$view = (string) file_get_contents(dirname(__DIR__) . '/views/modulos.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$uploadPosition = strpos($view, 'name="module_zip"');
$noticePosition = strpos($view, 'atestación global vigente');
$assert($uploadPosition !== false && $noticePosition !== false && $noticePosition > $uploadPosition, 'La promoción manual de ZIP explica la atestación global junto al selector de archivo.');
$assert(str_contains($view, 'ni activa el módulo automáticamente'), 'La pantalla preserva que la carga no activa automáticamente el módulo.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "module_package_upload_ui_contract_test: OK\n";
