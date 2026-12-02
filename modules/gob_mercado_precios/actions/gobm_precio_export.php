<?php
/**
 * NEX Obras · gob_mercado_precios · Export del listado de precios de mercado
 * (CSV/XLS/PDF) respetando los filtros activos de la vista.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_precios.exportar'], ['GET', 'POST']);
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
    $where .= ' AND (concepto LIKE ? OR descripcion LIKE ? OR fuente_nombre LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
    $filtros[] = 'búsqueda "' . $q . '"';
}
$uni = (string)($src['uni'] ?? '');
if (isset(gobm_unidades()[$uni])) { $where .= ' AND unidad = ?'; $params[] = $uni; $filtros[] = 'unidad ' . gobm_unidad_label($uni); }

$muni = trim((string)($src['muni'] ?? ''));
if ($muni !== '') { $where .= ' AND municipio = ?'; $params[] = $muni; $filtros[] = 'ubicación ' . $muni; }

$fia = (string)($src['fia'] ?? '');
if (isset(gobm_fiabilidades()[$fia])) { $where .= ' AND fiabilidad = ?'; $params[] = $fia; $filtros[] = 'fiabilidad ' . gobm_fiabilidades()[$fia]['label']; }

if ((string)($src['ver'] ?? '') === '1') { $where .= ' AND verificado = 1'; $filtros[] = 'solo verificados'; }
if ((string)($src['ban'] ?? '') === '1') { $where .= ' AND banco_id > 0'; $filtros[] = 'solo en banco'; }
if ($desde !== null) { $where .= ' AND date(created_at) >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT * FROM gob_mp_precios WHERE $where ORDER BY concepto ASC, precio_medio ASC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
    $rows[] = [
        (string)$p['concepto'],
        gobm_unidad_label((string)$p['unidad']),
        gob_money((float)$p['precio_min'], ''),
        gob_money((float)$p['precio_medio'], ''),
        gob_money((float)$p['precio_max'], ''),
        (string)($p['municipio'] ?? '—'),
        (int)$p['incluye_iva'] === 1 ? 'Sí' : 'No',
        (int)$p['incluye_mo'] === 1 ? 'Sí' : 'No',
        gob_date_es((string)($p['fecha_vigencia'] ?? '')),
        (string)($p['fuente_nombre'] ?? '—'),
        (string)($p['fuente_url'] ?? ''),
        gobm_fiabilidades()[(string)$p['fiabilidad']]['label'] ?? (string)$p['fiabilidad'],
        gobm_metodos()[(string)$p['metodo']]['label'] ?? (string)$p['metodo'],
        (int)$p['verificado'] === 1 ? 'Sí' : 'No',
        (int)$p['banco_id'] > 0 ? 'Sí (' . gobm_codigo_banco($p) . ')' : 'No',
    ];
}

gob_export_emit($fmt, 'precios_mercado_' . date('Ymd'),
    ['Concepto', 'Unidad', 'Mínimo €', 'Medio €', 'Máximo €', 'Ubicación', 'IVA incl.', 'Mano obra incl.',
     'Vigencia', 'Fuente', 'URL', 'Fiabilidad', 'Método', 'Verificado', 'En banco'],
    $rows,
    ['title' => 'Precios de mercado · ' . $periodo, 'orientation' => 'landscape',
     'filters' => $filtros ? implode(' · ', $filtros) : 'sin filtros']);
return;
