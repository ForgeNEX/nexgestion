<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/partials/grupo_permisos.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($view, 'admin-shell-card mb-5 rounded-[1.75rem]') && str_contains($view, 'data-group-permissions-view="1"'), 'La vista contextual de permisos usa una cabecera alineada con Configuración.');
$assert(str_contains($view, 'lg:grid-cols-12') && substr_count($view, 'md:col-span-4') === 3, 'Los filtros se presentan en una sola banda de tres columnas en desktop.');
$assert(str_contains($view, 'data-core-select') && str_contains($view, 'data-core-select-placeholder="Módulo"'), 'El selector de módulo reutiliza CoreSelect.');
$assert(!str_contains($view, 'md:grid-cols-2') && !str_contains($view, 'Selecciona una tarjeta de área para abrir todos sus permisos.</p>\n            </div>\n            <label'), 'La ayuda no genera una tarjeta vacía ni fuerza el buscador a una segunda fila.');
$assert(str_contains($view, 'data-group-permission-domain-card="1"') && str_contains($view, 'Editar permisos →'), 'La matriz de áreas y sus acciones conserva sus targets HTMX.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
