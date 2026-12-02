<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$module = $root . '/modules/taller_reparaciones';
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$actions = [];
foreach ((array) ($manifest['actions'] ?? []) as $action) {
    if (in_array((string) ($action['id'] ?? ''), ['save_finding', 'delete_finding'], true)) {
        $actions[(string) $action['id']] = $action;
    }
}

$assert(isset($actions['save_finding'], $actions['delete_finding']), 'El manifiesto registra las acciones de incidencias.');
foreach (['save_finding', 'delete_finding'] as $actionId) {
    $assert(($actions[$actionId]['view'] ?? '') === 'tr_orden', "{$actionId} pertenece a tr_orden.");
    $assert(($actions[$actionId]['permission'] ?? '') === 'tr_orden.editar', "{$actionId} exige edición de la orden.");
    $assert(($actions[$actionId]['methods'] ?? []) === ['POST'], "{$actionId} solo admite POST.");
    $actionFile = $module . '/actions/' . (string) ($actions[$actionId]['file'] ?? '');
    $assert(is_file($actionFile), "Existe el archivo de {$actionId}.");
}

$saveSource = (string) file_get_contents($module . '/actions/save_finding.php');
$deleteSource = (string) file_get_contents($module . '/actions/delete_finding.php');
foreach ([
    "tr_workshop_ensure_operational_schema(\$pdo)",
    'tr_vehicle_component_key_is_valid',
    'tr_vehicle_finding_severity_options',
    'tr_vehicle_finding_status_options',
    "status'] ?? '') === 'entregado'",
    'mod_tr_work_order_findings',
] as $needle) {
    $assert(str_contains($saveSource, $needle), 'save_finding valida y persiste ' . $needle . '.');
}
$assert(str_contains($deleteSource, '(string) $orderStatus === \'entregado\''), 'delete_finding bloquea órdenes entregadas.');
$assert(str_contains($deleteSource, 'id = ? AND work_order_id = ?'), 'delete_finding limita el borrado a la orden recibida.');

$bundleAction = null;
foreach ((array) ($manifest['actions'] ?? []) as $action) {
    if (($action['id'] ?? '') === 'vehicle_3d_bundle') {
        $bundleAction = $action;
        break;
    }
}
$assert(is_array($bundleAction), 'El manifiesto registra el bundle del blueprint del vehículo.');
$assert(($bundleAction['view'] ?? '') === 'tr_orden', 'El bundle del visor pertenece a tr_orden.');
$assert(($bundleAction['permission'] ?? '') === 'tr_orden.ver', 'El bundle del visor solo exige consulta de la orden.');
$assert(($bundleAction['methods'] ?? []) === ['GET'], 'El bundle del visor solo admite GET.');
$assert(is_file($module . '/actions/vehicle_3d_bundle.php'), 'Existe la acción que sirve el bundle del blueprint.');
$bundlePath = $module . '/assets/js/vehicle_3d.bundle.js';
$assert(is_file($bundlePath) && filesize($bundlePath) > 1000, 'El bundle del renderer 3D está generado.');
$assert(!is_dir($module . '/assets/vendor/three'), 'El módulo no duplica el vendor Three.js.');
$bundleSource = (string) file_get_contents($bundlePath);
$assert(str_contains($bundleSource, 'TallerVehiculo3D'), 'El bundle expone el renderer del blueprint del vehículo.');
$assert(str_contains($bundleSource, 'drawBlueprint'), 'El bundle contiene el dibujo 2D del blueprint.');

echo "Taller vehicle findings action contract tests passed\n";
