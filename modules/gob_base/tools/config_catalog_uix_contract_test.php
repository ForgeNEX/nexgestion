<?php
declare(strict_types=1);

$root = dirname(__DIR__, 3);
$viewPath = __DIR__ . '/../views/config.php';
$view = (string) file_get_contents($viewPath);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

require_once $root . '/helpers.php';

$assert(function_exists('ui_selectable_classes') && function_exists('ui_selected_attribute'), 'El core expone las primitives de selección requeridas.');
$assert(function_exists('ui_button_classes'), 'El core expone la primitive de botones requerida.');
$assert(str_contains($view, "ui_selected_attribute(\$cTipo === \$catTipo, 'current')"), 'La lista de catálogos marca la ubicación actual con aria-current.');
$assert(str_contains($view, "ui_selected_attribute(\$isEtapasPanel, 'current')"), 'Etapas del pipeline marca la ubicación actual con aria-current.');
$assert(substr_count($view, "ui_selectable_classes('row')") === 2, 'Ambos enlaces de navegación reutilizan la piel seleccionable del core.');
$assert(str_contains($view, "ui_button_classes('secondary', 'sm')") && str_contains($view, 'action=gobc_cat_export'), 'Exportar conserva su endpoint y adopta Core Button.');
$assert(str_contains($view, "\$catUrl(\$cTipo)") && str_contains($view, "\$catUrl(\$catEtapasSentinel)"), 'Los destinos de ambas listas permanecen intactos.');
$assert(!str_contains($view, "'bg-indigo-50 text-indigo-700 font-semibold'"), 'La selección ya no depende de una paleta condicional local.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "OK: la navegación de catálogos y su acción de exportación reutilizan las primitives UIX sin cambiar destinos.\n";
