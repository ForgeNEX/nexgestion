<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/modules/taller_reparaciones/lib/vehicle_components.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$catalog = tr_vehicle_component_catalog();
$assert(count($catalog) >= 20, 'El catálogo incluye las zonas mínimas del turismo.');
$assert(tr_vehicle_component_key_is_valid('engine'), 'El motor es una zona válida.');
$assert(tr_vehicle_component_key_is_valid('front_left_wheel'), 'La rueda delantera izquierda es válida.');
$assert(!tr_vehicle_component_key_is_valid('unknown_zone'), 'Una zona desconocida se rechaza.');
$assert(tr_vehicle_component_get('engine')['mesh'] === 'zone_engine', 'El motor tiene un nodo GLTF estable.');
$assert(count(array_unique(array_column($catalog, 'mesh'))) === count($catalog), 'Los nodos GLTF no se duplican.');
$assert(count(tr_vehicle_finding_severity_options()) === 5, 'Las severidades del diagnóstico están cerradas.');
$assert(count(tr_vehicle_finding_status_options()) === 4, 'Los estados del diagnóstico están cerrados.');
$assert(tr_vehicle_component_keys() === array_keys($catalog), 'El orden de claves es determinista.');
$assert(tr_vehicle_normalize_color('#FF0000') === '#ff0000', 'El color hexadecimal se normaliza en minúsculas.');
$assert(tr_vehicle_normalize_color('rojo') === '#587083', 'Los colores no hexadecimales usan el fallback seguro.');

echo "Taller vehicle component contract tests passed\n";
