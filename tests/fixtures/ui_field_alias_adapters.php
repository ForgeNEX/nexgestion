<?php

/** @ui-field-adapter Adaptador válido: retorna la primitiva core. */
function fixture_core_field(array $errors, string $key): string
{
    return ui_field_classes('text', 'sm') . (isset($errors[$key]) ? ' is-invalid' : '');
}

/** @ui-field-adapter Adaptador compuesto que conserva la clase core en una variable. */
function fixture_composed_field(int $chars = 0): string
{
    $base = ui_field_classes('text', 'sm', $chars > 0 ? 'auto' : 'block');
    return 'fixture-field ' . $base . ($chars > 0 ? ' w-20' : '');
}

/** @ui-field-adapter variants=text,select,textarea variant-arg=3 variant-default=text */
function fixture_variant_field(array $errors, string $key, string $variant = 'text'): string
{
    return ui_field_classes($variant, 'sm') . (isset($errors[$key]) ? ' is-invalid' : '');
}

/** @ui-field-adapter Anotación falsa: no retorna la primitiva. */
function fixture_fake_field(): string
{
    return 'px-3 py-2 border';
}

/** @ui-field-adapter La primitiva se calcula pero no forma parte de la salida. */
function fixture_unused_core_field(): string
{
    $base = ui_field_classes('text', 'sm');
    return 'px-3 py-2 border';
}

function fixture_unannotated_field(): string
{
    return ui_field_classes('text', 'sm');
}
