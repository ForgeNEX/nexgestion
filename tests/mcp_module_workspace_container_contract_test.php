<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$dockerfile = (string) file_get_contents($root . '/Dockerfile');
$dockerignore = (string) file_get_contents($root . '/.dockerignore');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(is_dir($root . '/modules/_plantilla') && is_file($root . '/modules/_plantilla/manifest.json'), 'La plantilla canónica existe en el árbol fuente.');
$assert(
    str_contains($dockerignore, "modules/*\n!modules/_plantilla/\n!modules/_plantilla/**"),
    'El contexto Docker excluye módulos fuente salvo la plantilla canónica requerida por MCP.'
);
$bundleCopy = strpos($dockerfile, 'COPY docker/build/modules /var/www/html/modules');
$templateCopy = strpos($dockerfile, 'COPY modules/_plantilla /var/www/html/modules/_plantilla');
$assert($bundleCopy !== false && $templateCopy !== false && $templateCopy > $bundleCopy, 'La imagen copia la plantilla canónica después del bundle de módulos.');
$assert(str_contains($dockerfile, 'command -v php >/dev/null') && str_contains($dockerfile, 'php -v >/dev/null'), 'La imagen falla al construir si no incluye PHP CLI para validate_module.');
$assert(str_contains($dockerignore, '!tests/lib/ui_handwritten_criteria.php') && str_contains($dockerfile, 'COPY tests/lib/ui_handwritten_criteria.php /var/www/html/tests/lib/ui_handwritten_criteria.php'), 'La imagen incluye sólo el criterio UI requerido por validate_module.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "mcp_module_workspace_container_contract_test: OK\n";
