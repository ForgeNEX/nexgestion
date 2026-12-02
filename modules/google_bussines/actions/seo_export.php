<?php
/**
 * GOOGLE BUSINESS · seo_export — exporta las keywords SEO de la ficha con sus
 * posiciones (CSV / Excel / PDF) vía gb_export_emit. POST desde el menú
 * Exportar de gb_seo: format + period/month/year/from/to (gb_export_period,
 * aplicado a las mediciones de gb_rankings) + listing_id oculto.
 * Emite el body y hace `return;` (no-array).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_seo.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];

$listingId = (int)($_POST['listing_id'] ?? 0);
$listing   = $listingId ? gb_listing($listingId) : null;
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha indicada no existe.']);
}

[$pFrom, $pTo, $pDesc] = gb_export_period($_POST);

$st = $pdo->prepare('SELECT * FROM gb_keywords WHERE listing_id = ? ORDER BY (posicion IS NULL), posicion, keyword');
$st->execute([$listingId]);
$keywords = $st->fetchAll(PDO::FETCH_ASSOC);

// Estadísticas de mediciones del periodo por keyword (fechas como binds PHP).
$sqlStats = 'SELECT COUNT(*) AS n, MIN(posicion) AS mejor, MAX(fecha) AS ultima
               FROM gb_rankings WHERE keyword_id = ?';
$statsParams = [];
if ($pFrom !== null) { $sqlStats .= ' AND fecha >= ?'; $statsParams[] = $pFrom; }
if ($pTo   !== null) { $sqlStats .= ' AND fecha <= ?'; $statsParams[] = $pTo; }
$stStats = $pdo->prepare($sqlStats);

$tendencias = gb_tendencias();
$header = ['Keyword', 'Volumen/mes', 'Tendencia', 'Dificultad', 'Posición actual', 'Posición anterior',
           'Delta', 'Viral', 'Gap', 'Estacional', 'Origen', 'Activa',
           'Mediciones (periodo)', 'Mejor posición (periodo)', 'Última medición'];
$rows = [];
foreach ($keywords as $k) {
    $stStats->execute(array_merge([(int)$k['id']], $statsParams));
    $stats = $stStats->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'mejor' => null, 'ultima' => null];
    $delta = ($k['posicion'] !== null && $k['posicion_anterior'] !== null)
        ? (int)$k['posicion_anterior'] - (int)$k['posicion'] : null;
    $rows[] = [
        (string)$k['keyword'],
        $k['volumen'] !== null ? gb_num($k['volumen']) : '',
        $tendencias[$k['tendencia']]['label'] ?? (string)$k['tendencia'],
        $k['dificultad'] !== null ? $k['dificultad'] . '/100' : '',
        $k['posicion'] !== null ? '#' . (int)$k['posicion'] : 'Sin datos',
        $k['posicion_anterior'] !== null ? '#' . (int)$k['posicion_anterior'] : '',
        $delta === null ? '' : ($delta > 0 ? '+' . $delta : (string)$delta),
        (int)$k['viral'] ? 'Sí' : 'No',
        (int)$k['es_gap'] ? 'Sí' : 'No',
        (int)$k['estacional'] ? 'Sí' : 'No',
        $k['origen'] === 'radar' ? 'Radar' : 'Manual',
        (int)$k['activo'] ? 'Sí' : 'No',
        (string)(int)($stats['n'] ?? 0),
        $stats['mejor'] !== null ? '#' . (int)$stats['mejor'] : '',
        gb_date_es($stats['ultima'] ?? null),
    ];
}

$format = in_array((string)($_POST['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? (string)($_POST['format'] ?? 'csv') : 'csv';
gb_export_emit($format, 'gb_seo_keywords_' . date('Ymd_His'), $header, $rows, [
    'title'       => 'SEO local · Keywords y posiciones — ' . $listing['nombre'] . ' (' . count($rows) . ')',
    'filters'     => 'Ficha: ' . $listing['nombre'] . ' · ' . $pDesc,
    'orientation' => 'landscape',
]);
return;
