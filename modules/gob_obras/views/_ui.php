<?php
/**
 * Presentación de campos para las vistas de gob_obras.
 */

if (!function_exists('gobo_view_field_cls')) {
    /** @ui-field-adapter variants=text,select,file,choice variant-arg=3 variant-default=text */
    function gobo_view_field_cls(array $errors, string $key, string $variant = 'text', string $width = 'block'): string
    {
        return ui_field_classes($variant, 'sm', $width) . (isset($errors[$key]) ? ' gob-invalid' : '');
    }
}
