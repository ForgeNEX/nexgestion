<?php
/**
 * NEX Obras · gob_mercado_precios · Export del listado de estudios de precios
 * (CSV/XLS/PDF) respetando los filtros activos.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_mercado.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = gob_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (titulo LIKE ? OR concepto LIKE ? OR municipio LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
    $filtros[] = 'búsqueda "' . $q . '"';
}
$est = (string)($src['est'] ?? '');
if (isset(gobm_estados_estudio()[$est])) { $where .= ' AND estado = ?'; $params[] = $est; $filtros[] = 'estado ' . gobm_estados_estudio()[$est]['label']; }
if ($desde !== null) { $where .= ' AND date(created_at) >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT * FROM gob_mp_estudios WHERE $where ORDER BY updated_at DESC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $e) {
    $rows[] = [
        (string)$e['titulo'],
        (string)$e['concepto'],
        gobm_unidad_label((string)$e['unidad']),
        (string)($e['municipio'] ?? '—'),
        gobm_estados_estudio()[(string)$e['estado']]['label'] ?? (string)$e['estado'],
        (int)$e['n_resultados'],
        (int)$e['n_precios'],
        (float)$e['precio_medio'] > 0 ? gob_money((float)$e['precio_min'], '') . ' – ' . gob_money((float)$e['precio_max'], '') : '—',
        (float)$e['precio_medio'] > 0 ? gob_money((float)$e['precio_medio'], '') : '—',
        gob_datetime_es((string)($e['buscado_at'] ?? '')),
        (string)$e['consulta'],
    ];
}

gob_export_emit($fmt, 'estudios_precios_' . date('Ymd'),
    ['Estudio', 'Concepto', 'Unidad', 'Ubicación', 'Estado', 'Resultados', 'Precios', 'Horquilla', 'Medio', 'Última búsqueda', 'Consulta lanzada'],
    $rows,
    ['title' => 'Estudios de precios de mercado · ' . $periodo, 'orientation' => 'landscape',
     'filters' => $filtros ? implode(' · ', $filtros) : 'sin filtros']);
return;
