<?php
/**
 * NEX Obras · gob_obras · gobo_obra_geocode — geocodifica BAJO DEMANDA la
 * dirección escrita en el formulario de obra (botón "Localizar dirección").
 *
 * No se dispara al teclear a propósito: cada clic del usuario es como mucho UNA
 * petición saliente, y solo si la dirección no estaba ya en la caché
 * (gob_geocache). Toda la lógica de red, caché, throttle de 1 req/s y
 * degradación vive en gobo_geocode() (lib.php).
 *
 * Devuelve JSON para gobPost: {ok, msg, coords, lat, lon, display_name,
 * map_url, embed_url}. Si falla la red o no hay coincidencias devuelve
 * ok=false con un mensaje explicativo — nunca coordenadas inventadas.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_form.editar', 'gobo_proyecto_form.crear', 'gobo_proyectos.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$direccion = trim((string)($_POST['direccion'] ?? ''));
if ($direccion === '') {
    return ['ok' => false, 'msg' => 'Escribe primero la dirección de la obra.', 'type' => 'error'];
}

if (!gobo_geocoding_enabled()) {
    return ['ok' => false, 'type' => 'error',
            'msg' => 'La geocodificación online está desactivada en este CRM (ajuste gob_geocoding_enabled). Escribe las coordenadas a mano.'];
}

$res = gobo_geocode($pdo, $direccion);
if (!$res['ok']) {
    return ['ok' => false, 'msg' => $res['msg'], 'type' => 'error'];
}

$coords = gobo_geo_format((float)$res['lat'], (float)$res['lon']);

return [
    'ok'           => true,
    'type'         => 'success',
    'msg'          => $res['msg'],
    'coords'       => $coords,
    'lat'          => (float)$res['lat'],
    'lon'          => (float)$res['lon'],
    'cached'       => (bool)($res['cached'] ?? false),
    'display_name' => (string)($res['display_name'] ?? ''),
    'map_url'      => gobo_map_url($coords),
    'embed_url'    => gobo_map_embed_url($coords),
];
