<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$saveOrder = (string) file_get_contents($root . '/modules/taller_reparaciones/actions/save_order.php');
$reception = (string) file_get_contents($root . '/modules/taller_reparaciones/views/recepcion.php');
$order = (string) file_get_contents($root . '/modules/taller_reparaciones/views/orden.php');
$renderer = (string) file_get_contents($root . '/modules/taller_reparaciones/assets/js/vehicle_3d.js');

$assert(str_contains($saveOrder, 'tr_vehicle_normalize_color'), 'La creación normaliza el color de carrocería.');
$assert(str_contains($saveOrder, 'UPDATE mod_tr_vehicles SET color = ?'), 'La recepción actualiza el color del vehículo seleccionado.');
$assert(str_contains($reception, 'name="color"') && str_contains($reception, 'data-vehicle-color'), 'La recepción expone el selector de color.');
$assert(str_contains($reception, 'data-color=') && str_contains($reception, 'setVehicleColor'), 'La selección de vehículos hidrata el color persistido.');
$assert(str_contains($order, 'v.color') && str_contains($order, 'data-vehicle-body-color'), 'La orden pasa el color guardado al visor.');
$assert(str_contains($renderer, 'normalizeBodyColor') && str_contains($renderer, 'hexToRgba'), 'El blueprint normaliza y aplica el color de carrocería.');
$assert(str_contains($renderer, 'drawBlueprint') && str_contains($renderer, 'bodyColor'), 'El blueprint conserva el color del vehículo en su composición visual.');

echo "Taller vehicle color contract tests passed\n";
