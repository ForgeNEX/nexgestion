<?php
/**
 * Utilidad interna para partials CoreList.
 * Mantiene los atributos declarativos seguros sin acoplarlos a un modulo.
 */

if (!function_exists('core_list_render_attributes')) {
    /** @param array<string, scalar|null> $attributes */
    function core_list_render_attributes(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            if (!preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/', (string) $name)) {
                continue;
            }
            if ($value === null || $value === false) {
                continue;
            }
            $escapedName = htmlspecialchars((string) $name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            if ($value === true) {
                $html .= ' ' . $escapedName;
                continue;
            }
            $escapedValue = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html .= ' ' . $escapedName . '="' . $escapedValue . '"';
        }

        return $html;
    }
}
