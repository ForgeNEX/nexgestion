<?php
/**
 * GOOGLE BUSINESS · reviews_export — exporta la bandeja de reseñas (CSV/Excel/PDF).
 * POST desde el menú Exportar de gb_reviews: period/month/year/from/to/format
 * (gb_export_period sobre la fecha de la reseña) + los MISMOS filtros del
 * listado que viajan como hidden (listing_id, q, rating, resp, desde, hasta).
 * Emite con gb_export_emit y hace `return;` (no-array): el body ya salió.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_reviews.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];

[$pFrom, $pTo, $pDesc] = gb_export_period($_POST);
$where = '1=1'; $params = []; $filtrosTxt = [$pDesc];
if ($pFrom !== null) { $where .= ' AND r.fecha >= ?'; $params[] = $pFrom . ' 00:00:00'; }
if ($pTo   !== null) { $where .= ' AND r.fecha <= ?'; $params[] = $pTo . ' 23:59:59'; }

$listingId = (int)($_POST['listing_id'] ?? 0);
if ($listingId > 0) {
    $where .= ' AND r.listing_id = ?'; $params[] = $listingId;
    $l = gb_listing($listingId, true);
    $filtrosTxt[] = 'Ficha: ' . ($l['nombre'] ?? ('#' . $listingId));
}
$q = trim((string)($_POST['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (r.autor LIKE ? OR r.texto LIKE ? OR r.respuesta LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
    $filtrosTxt[] = 'Búsqueda «' . $q . '»';
}
$rating = (int)($_POST['rating'] ?? 0);
if ($rating >= 1 && $rating <= 5) {
    $where .= ' AND r.rating = ?'; $params[] = $rating;
    $filtrosTxt[] = 'Estrellas: ' . $rating . '★';
}
$resp = (string)($_POST['resp'] ?? '');
if ($resp === '1' || $resp === '0') {
    $where .= ' AND r.respondida = ?'; $params[] = (int)$resp;
    $filtrosTxt[] = $resp === '1' ? 'Respondidas' : 'Sin responder';
}
$desde = trim((string)($_POST['desde'] ?? ''));
if ($desde !== '') {
    $where .= ' AND r.fecha >= ?'; $params[] = $desde . ' 00:00:00';
    $filtrosTxt[] = 'Desde ' . gb_date_es($desde);
}
$hasta = trim((string)($_POST['hasta'] ?? ''));
if ($hasta !== '') {
    $where .= ' AND r.fecha <= ?'; $params[] = $hasta . ' 23:59:59';
    $filtrosTxt[] = 'Hasta ' . gb_date_es($hasta);
}

$st = $pdo->prepare("SELECT r.*, l.nombre AS listing_nombre
                       FROM gb_reviews r
                       LEFT JOIN gb_listings l ON l.id = r.listing_id
                      WHERE $where ORDER BY r.fecha DESC, r.id DESC");
$st->execute($params);
$reviews = $st->fetchAll(PDO::FETCH_ASSOC);

$origenes = ['manual' => 'Manual', 'ia' => 'Con IA', 'auto' => 'Automática'];
$header = ['Ficha', 'Autor', 'Estrellas', 'Reseña', 'Fecha', 'Respondida', 'Respuesta',
           'Fecha respuesta', 'Origen respuesta', 'Ticket'];
$rows = [];
foreach ($reviews as $r) {
    $rows[] = [
        (string)($r['listing_nombre'] ?? ''),
        trim((string)($r['autor'] ?? '')) ?: 'Anónimo',
        (int)$r['rating'],
        (string)($r['texto'] ?? ''),
        gb_datetime_es($r['fecha']),
        (int)$r['respondida'] === 1 ? 'Sí' : 'No',
        (string)($r['respuesta'] ?? ''),
        gb_datetime_es($r['fecha_respuesta']),
        $r['origen_respuesta'] !== null ? ($origenes[$r['origen_respuesta']] ?? (string)$r['origen_respuesta']) : '',
        !empty($r['ticket_id']) ? '#' . (int)$r['ticket_id'] : '',
    ];
}

$format = in_array((string)($_POST['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? (string)($_POST['format'] ?? 'csv') : 'csv';
gb_export_emit($format, 'gb_reviews_' . date('Ymd_His'), $header, $rows, [
    'title'       => 'Reseñas de Google Business (' . count($rows) . ')',
    'filters'     => implode(' · ', $filtrosTxt),
    'orientation' => 'landscape',
]);
return;
