<?php
declare(strict_types=1);

function ui_field_classes(string $variant = 'text', string $size = 'md', string $width = 'block', string $family = 'body'): string
{
    return "core-field:{$variant}:{$size}:{$width}:{$family}";
}

require_once __DIR__ . '/../views/_ui.php';

function expect_view_uix(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "view_uix_contract_test: {$message}\n");
        exit(1);
    }
}

expect_view_uix(
    gobo_view_field_cls([], '', 'select') === 'core-field:select:sm:block:body',
    'El adaptador de select delega en ui_field_classes con variante select.'
);
expect_view_uix(
    gobo_view_field_cls([], '', 'file') === 'core-field:file:sm:block:body',
    'El adaptador de fichero delega en ui_field_classes con variante file.'
);
expect_view_uix(
    gobo_view_field_cls([], '', 'choice', 'auto') === 'core-field:choice:sm:auto:body',
    'El adaptador de elección conserva la variante choice.'
);
expect_view_uix(
    gobo_view_field_cls(['nombre' => 'Requerido'], 'nombre') === 'core-field:text:sm:block:body gob-invalid',
    'El adaptador conserva el estado de validación local.'
);

fwrite(STDOUT, "view_uix_contract_test: OK\n");
