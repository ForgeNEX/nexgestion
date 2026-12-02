<?php
/**
 * GOOGLE BUSINESS · radar_export — exporta los datos del radar de la ficha
 * (competidores vigilados + keywords) en CSV vía gb_export_emit. La acción
 * emite su propio body y hace `return;` (contrato del router).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_radar.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

$pdo       = $GLOBALS['pdo'];
$listingId = (int)($_POST['listing_id'] ?? 0);
$listing   = gb_listing($listingId);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}

$header = ['Bloque', 'Nombre / Keyword', 'Categoría / Origen', 'Rating / Posición', 'Reseñas / Volumen',
           'Posts mes / Tendencia', 'Completitud % / Dificultad', 'Distancia km / Gap', 'Keywords / Estacional', 'Detectado por radar / Viral'];
$rows = [];

$st = $pdo->prepare('SELECT * FROM gb_competidores WHERE listing_id = ? ORDER BY activo DESC, num_reviews DESC');
$st->execute([$listingId]);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
    $rows[] = [
        'Competidor' . ((int)$c['activo'] === 1 ? '' : ' (pausado)'),
        (string)$c['nombre'],
        (string)($c['categoria_principal'] ?? ''),
        $c['rating'] !== null ? str_replace('.', ',', (string)$c['rating']) : '',
        (string)($c['num_reviews'] ?? ''),
        (string)($c['posts_mes'] ?? ''),
        (string)($c['completitud'] ?? ''),
        $c['distancia_km'] !== null ? str_replace('.', ',', (string)$c['distancia_km']) : '',
        implode(' | ', gb_json_list($c['keywords'] ?? '')),
        (int)$c['detectado_auto'] === 1 ? 'Sí' : 'No',
    ];
}

$st = $pdo->prepare('SELECT * FROM gb_keywords WHERE listing_id = ? AND activo = 1 ORDER BY volumen DESC');
$st->execute([$listingId]);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $k) {
    $rows[] = [
        'Keyword',
        (string)$k['keyword'],
        (string)$k['origen'],
        $k['posicion'] !== null ? (string)$k['posicion'] : 'sin datos',
        (string)($k['volumen'] ?? ''),
        gb_tendencias()[(string)$k['tendencia']]['label'] ?? (string)$k['tendencia'],
        (string)($k['dificultad'] ?? ''),
        (int)$k['es_gap'] === 1 ? 'Gap' : '',
        (int)$k['estacional'] === 1 ? 'Estacional' : '',
        (int)$k['viral'] === 1 ? 'Sí' : 'No',
    ];
}

$slug = strtolower((string)preg_replace('/[^a-z0-9]+/i', '_', (string)$listing['nombre']));
gb_export_emit('csv', 'radar_' . trim($slug, '_') . '_' . date('Ymd'), $header, $rows, [
    'title'   => 'Radar de competencia · ' . $listing['nombre'],
    'filters' => 'Competidores y keywords vigilados por el radar',
]);
return;
