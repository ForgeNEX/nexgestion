<?php
/**
 * GOOGLE BUSINESS · posts_export — exporta el calendario de publicaciones.
 * CSV / Excel / PDF vía gb_export_emit (contrato router: emite y `return;`).
 * Respeta los filtros del listado (listing_id, q, tipo, estado) y el periodo
 * del menú Exportar (gb_export_period sobre la fecha relevante del post:
 * publicado → programado → creado).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_posts.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];

$format    = in_array((string)($_POST['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? (string)($_POST['format'] ?? 'csv') : 'csv';
$listingId = (int)($_POST['listing_id'] ?? 0);
$tipos     = gb_tipos_post();
$estados   = gb_estados_post();
$botones   = gb_botones_post();

$fechaExpr = "COALESCE(NULLIF(p.fecha_publicado, ''), NULLIF(p.fecha_programada, ''), p.created_at)";
$where  = 'l.deleted_at IS NULL';
$params = [];
$filtros = [];

if ($listingId > 0) {
    $where .= ' AND p.listing_id = ?'; $params[] = $listingId;
    $l = gb_listing($listingId);
    $filtros[] = 'Ficha: ' . ($l['nombre'] ?? ('#' . $listingId));
}
$q = trim((string)($_POST['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (p.titulo LIKE ? OR p.texto LIKE ?)';
    array_push($params, "%$q%", "%$q%");
    $filtros[] = 'Búsqueda: «' . $q . '»';
}
$tipoGet = trim((string)($_POST['tipo'] ?? ''));
if ($tipoGet !== '' && isset($tipos[$tipoGet])) {
    $where .= ' AND p.tipo = ?'; $params[] = $tipoGet;
    $filtros[] = 'Tipo: ' . $tipos[$tipoGet]['label'];
}
$estadoGet = trim((string)($_POST['estado'] ?? ''));
if ($estadoGet !== '' && isset($estados[$estadoGet])) {
    $where .= ' AND p.estado = ?'; $params[] = $estadoGet;
    $filtros[] = 'Estado: ' . $estados[$estadoGet]['label'];
}
[$from, $to, $periodoDesc] = gb_export_period($_POST);
if ($from !== null) { $where .= " AND $fechaExpr >= ?"; $params[] = $from . ' 00:00:00'; }
if ($to   !== null) { $where .= " AND $fechaExpr <= ?"; $params[] = $to . ' 23:59:59'; }
$filtros[] = $periodoDesc;

$st = $pdo->prepare("SELECT p.*, l.nombre AS listing_nombre
                       FROM gb_posts p
                       JOIN gb_listings l ON l.id = p.listing_id
                      WHERE $where
                   ORDER BY $fechaExpr ASC, p.id ASC");
$st->execute($params);
$posts = $st->fetchAll(PDO::FETCH_ASSOC);

$header = ['Fecha', 'Ficha', 'Tipo', 'Título', 'Texto', 'Estado', 'Programada para', 'Publicada el',
           'Inicio vigencia', 'Fin vigencia', 'Botón CTA', 'URL botón', 'Imagen', 'IA', 'Lote multi-ficha'];
$rows = [];
foreach ($posts as $p) {
    $fRef = $p['estado'] === 'publicado' ? $p['fecha_publicado'] : ($p['fecha_programada'] ?: $p['created_at']);
    $rows[] = [
        gb_date_es($fRef),
        (string)$p['listing_nombre'],
        $tipos[$p['tipo']]['label'] ?? (string)$p['tipo'],
        (string)$p['titulo'],
        (string)($p['texto'] ?? ''),
        $estados[$p['estado']]['label'] ?? (string)$p['estado'],
        gb_datetime_es($p['fecha_programada']),
        gb_datetime_es($p['fecha_publicado']),
        gb_date_es($p['fecha_inicio']),
        gb_date_es($p['fecha_fin']),
        ($p['boton'] ?? 'ninguno') !== 'ninguno' ? ($botones[$p['boton']]['label'] ?? (string)$p['boton']) : '—',
        (string)($p['boton_url'] ?? ''),
        (string)($p['imagen_path'] ?? ''),
        (int)$p['origen_ia'] === 1 ? 'Sí' : 'No',
        (string)($p['grupo_uuid'] ?? ''),
    ];
}

gb_export_emit($format, 'publicaciones_google_' . date('Ymd_His'), $header, $rows, [
    'title'       => 'Calendario de publicaciones · Google Business',
    'filters'     => implode(' · ', $filtros),
    'orientation' => 'landscape',
]);
return;
