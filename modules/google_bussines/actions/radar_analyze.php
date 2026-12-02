<?php
/**
 * GOOGLE BUSINESS · radar_analyze — «Analizar ahora»: ejecuta el radar de la
 * ficha de forma FORZADA (ignora la frecuencia configurada) y devuelve el
 * resumen en lenguaje natural + contadores de lo generado.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_radar.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/radar.php';

$listingId = (int)($_POST['listing_id'] ?? 0);
$listing   = gb_listing($listingId);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}

$r = gb_radar_run($listingId, true);
if (empty($r['ok'])) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => (string)($r['msg'] ?? 'No se pudo ejecutar el análisis.')]);
}

return gb_action_respond([
    'ok'                  => true,
    'ejecutado'           => true,
    'run_id'              => $r['run_id'] ?? 0,
    'fuente'              => $r['fuente'] ?? '',
    'resumen'             => $r['resumen'] ?? '',
    'snapshots'           => $r['snapshots'] ?? 0,
    'competidores_nuevos' => $r['competidores_nuevos'] ?? 0,
    'competidor_nuevo'    => $r['competidor_nuevo'] ?? null,
    'keywords_nuevas'     => $r['keywords_nuevas'] ?? 0,
    'alertas'             => $r['alertas'] ?? 0,
    'recomendaciones'     => $r['recomendaciones'] ?? 0,
    'msg'                 => 'Radar de «' . $listing['nombre'] . '» — ' . (string)($r['msg'] ?? 'análisis completado.'),
]);
