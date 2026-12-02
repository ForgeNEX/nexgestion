<?php

declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__) . '/views/notas.php');
if (!is_string($source)) {
    fwrite(STDERR, "No se pudo leer views/notas.php.\n");
    exit(1);
}

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if ($condition) {
        echo "[PASS] {$message}\n";
        return;
    }
    $failures++;
    fwrite(STDERR, "[FAIL] {$message}\n");
};

$assert(
    str_contains($source, 'setSelectValue(fields.category, button.dataset.category')
        && str_contains($source, 'getSelectValue(fields.category)'),
    'La edición rehidrata y lee la categoría mediante el control vivo de CoreSelect.'
);
$assert(
    str_contains($source, 'evt.detail.parameters.category = String(getSelectValue(fields.category)'),
    'La frontera HTMX envía explícitamente la categoría visible.'
);
$assert(
    !str_contains($source, "fields.category.value = button.dataset.category"),
    'Notas no vuelve a escribir la categoría sobre una referencia nativa obsoleta.'
);
$assert(
    str_contains($source, 'notas_view_category_palette((string) ($item[\'category\'] ?? \'General\'), $managedCategoryColorByName)')
        && str_contains($source, 'notas_view_is_dark_color($categoryColor)'),
    'La cuadrícula usa el color gestionado de la categoría y adapta el contraste.'
);

if ($failures > 0) {
    fwrite(STDERR, "Failures: {$failures}\n");
    exit(1);
}

echo "note_category_core_select_contract_test: OK\n";
