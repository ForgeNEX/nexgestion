<?php
/**
 * gobp_cat_export · Exporta el catálogo propio de precios (CSV/Excel/PDF-print).
 * Respeta los filtros de búsqueda y categoría si vienen en el request.
 * Emite el fichero con gob_export_emit y hace return; (no devuelve array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_catalogo.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$q   = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
$cat = (string)($_POST['cat'] ?? $_GET['cat'] ?? '');

$where = '1=1'; $params = []; $filtros = [];
if ($q !== '') {
    $where .= ' AND (codigo LIKE ? OR descripcion LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $filtros[] = 'Búsqueda: "' . $q . '"';
}
if (isset(gob_categorias_material()[$cat])) {
    $where .= ' AND categoria = ?'; $params[] = $cat;
    $filtros[] = 'Categoría: ' . gob_categorias_material()[$cat]['label'];
}

$st = $pdo->prepare("SELECT * FROM gob_catalogo WHERE $where ORDER BY codigo");
$st->execute($params);

$rows = array_map(fn($r) => [
    $r['codigo'],
    $r['descripcion'],
    gobp_unidades()[$r['unidad']]['label'] ?? $r['unidad'],
    gob_money($r['precio']),
    gob_categorias_material()[$r['categoria']]['label'] ?? $r['categoria'],
    gob_date_es($r['updated_at']),
], $st->fetchAll(PDO::FETCH_ASSOC));

gob_export_emit($fmt, 'catalogo_precios',
    ['Código', 'Descripción', 'Unidad', 'Precio', 'Categoría', 'Actualizado'],
    $rows, ['title' => 'Catálogo propio de precios', 'filters' => $filtros ? implode(' · ', $filtros) : 'Catálogo completo', 'orientation' => 'landscape']);
return;
