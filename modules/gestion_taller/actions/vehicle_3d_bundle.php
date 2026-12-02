<?php

require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtot_orden.ver', 'gt_orden.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}

$bundlePath = __DIR__ . '/../assets/js/vehicle_3d.bundle.js';
if (!is_file($bundlePath)) {
    http_response_code(503);
    return ['ok' => false, 'error' => 'El visor técnico no está disponible.'];
}

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: private, max-age=300');
readfile($bundlePath);
// Termina aquí: si se devuelve un array, el router pinta además la vista detrás del JS
// (JS + HTML = error de sintaxis) y el mapa del vehículo salía en blanco.
exit;
