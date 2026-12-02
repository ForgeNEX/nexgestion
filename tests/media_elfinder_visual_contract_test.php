<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$theme = (string) file_get_contents($root . '/assets/css/elfinder-theme.css');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($theme, 'color-scheme: dark;'), 'El override declara el tema oscuro del explorador.');
$assert(str_contains($theme, 'background: #030E20 !important;'), 'El área de trabajo conserva la superficie Material Dark Blue.');
$assert(str_contains($theme, 'background: transparent !important;') && str_contains($theme, 'font-family: material, sans-serif !important;'), 'La toolbar no hereda botones blancos ni iconos legacy.');
$assert(str_contains($theme, '#elfinder *,') && str_contains($theme, 'box-sizing: content-box;'), 'Los descendientes conservan el box model nativo requerido por elFinder.');
$assert(!str_contains($theme, 'width: 20px !important;') && !str_contains($theme, 'line-height: 20px !important;'), 'El override no agranda la caja del glifo dentro del buttonset con overflow hidden.');
$assert(str_contains($theme, 'color: #7F8EA5 !important;') && str_contains($theme, 'opacity: 0.78 !important;'), 'Las acciones no disponibles mantienen contraste legible sobre la toolbar oscura.');
$assert(str_contains($theme, 'color: #C2D7F9 !important;'), 'Los nombres de archivo mantienen contraste sobre la superficie oscura.');
$assert(str_contains($theme, 'padding: 4px 8px 4px 35px !important;') && str_contains($theme, 'padding-left: 33px !important;'), 'El árbol lateral reserva el espacio de flecha e icono antes del texto.');
$assert(str_contains($theme, 'border-left: 2px solid #367BEC !important;') && str_contains($theme, 'color: #7AA8E8 !important;'), 'El árbol lateral usa la selección e iconografía azul Material, sin acento naranja.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
