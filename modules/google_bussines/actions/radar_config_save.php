<?php
/**
 * GOOGLE BUSINESS · radar_config_save — guarda la configuración del radar de
 * la ficha (frecuencia, radio, zona, fuentes y máximo de competidores).
 * Upsert portable sobre gb_radar_config (UNIQUE listing_id) conservando
 * ultimo_analisis.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_radar.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/radar.php';

$pdo       = $GLOBALS['pdo'];
$listingId = (int)($_POST['listing_id'] ?? 0);
$listing   = gb_listing($listingId);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}

$errors = [];

$frecuencia = (string)($_POST['frecuencia'] ?? 'semanal');
if (!isset(gb_radar_frecuencias()[$frecuencia])) $errors['frecuencia'] = 'Frecuencia no válida.';

$radio = gb_dec($_POST['radio_km'] ?? '');
if ($radio === null || $radio <= 0 || $radio > 100) $errors['radio_km'] = 'Indica un radio entre 0,1 y 100 km.';

$zona = trim((string)($_POST['zona'] ?? ''));
if (function_exists('mb_substr')) $zona = mb_substr($zona, 0, 160);

$maxComp = (int)($_POST['max_competidores'] ?? 8);
if ($maxComp < 1 || $maxComp > 25) $errors['max_competidores'] = 'Entre 1 y 25 competidores vigilados.';

$catalogo = gb_radar_fuentes();
$fuentes  = [];
foreach ((array)($_POST['fuentes'] ?? []) as $f) {
    if (isset($catalogo[(string)$f])) $fuentes[] = (string)$f;
}
$fuentes = array_values(array_unique($fuentes));
if (!$fuentes) $errors['fuentes'] = 'Selecciona al menos una fuente de datos.';

if ($errors) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'errors' => $errors, 'old' => $_POST,
                              'msg' => 'Revisa los campos marcados de la configuración del radar.']);
}

$fuentesJson = json_encode($fuentes, JSON_UNESCAPED_UNICODE);
$st = $pdo->prepare('SELECT id FROM gb_radar_config WHERE listing_id = ?');
$st->execute([$listingId]);
if ($st->fetchColumn() !== false) {
    $pdo->prepare('UPDATE gb_radar_config SET frecuencia = ?, radio_km = ?, zona = ?, fuentes = ?, max_competidores = ? WHERE listing_id = ?')
        ->execute([$frecuencia, $radio, $zona, $fuentesJson, $maxComp, $listingId]);
} else {
    $pdo->prepare('INSERT INTO gb_radar_config (listing_id, frecuencia, radio_km, zona, fuentes, max_competidores, ultimo_analisis)
                   VALUES (?,?,?,?,?,?,NULL)')
        ->execute([$listingId, $frecuencia, $radio, $zona, $fuentesJson, $maxComp]);
}

gb_historial_log($listingId, 'sistema', 'Configuración del radar', null,
    'Frecuencia ' . $frecuencia . ' · radio ' . str_replace('.', ',', (string)$radio) . ' km · '
    . count($fuentes) . ' fuente' . (count($fuentes) === 1 ? '' : 's') . ' · máx. ' . $maxComp . ' competidores');

return gb_action_respond(['ok' => true, 'msg' => 'Configuración del radar de «' . $listing['nombre'] . '» guardada.']);
