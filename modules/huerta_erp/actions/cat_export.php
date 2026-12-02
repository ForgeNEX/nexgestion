<?php
/**
 * cat_export · Exporta el catálogo propio de precios (CSV/Excel/PDF-print).
 * Respeta los filtros de búsqueda y categoría si vienen en el request.
 * Emite el fichero con hue_export_emit y hace return; (no devuelve array).
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_catalogo.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$q   = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
$cat = (string)($_POST['cat'] ?? $_GET['cat'] ?? '');

$where = '1=1'; $params = []; $filtros = [];
if ($q !== '') {
    $where .= ' AND (codigo LIKE ? OR descripcion LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $filtros[] = 'Búsqueda: "' . $q . '"';
}
if (isset(hue_categorias_material()[$cat])) {
    $where .= ' AND categoria = ?'; $params[] = $cat;
    $filtros[] = 'Categoría: ' . hue_categorias_material()[$cat]['label'];
}

$st = $pdo->prepare("SELECT * FROM hue_catalogo WHERE $where ORDER BY codigo");
$st->execute($params);

$rows = array_map(fn($r) => [
    $r['codigo'],
    $r['descripcion'],
    hue_unidades()[$r['unidad']]['label'] ?? $r['unidad'],
    hue_money($r['precio']),
    hue_categorias_material()[$r['categoria']]['label'] ?? $r['categoria'],
    hue_date_es($r['updated_at']),
], $st->fetchAll(PDO::FETCH_ASSOC));

hue_export_emit($fmt, 'catalogo_precios',
    ['Código', 'Descripción', 'Unidad', 'Precio', 'Categoría', 'Actualizado'],
    $rows, ['title' => 'Catálogo propio de precios', 'filters' => $filtros ? implode(' · ', $filtros) : 'Catálogo completo', 'orientation' => 'landscape']);
return;
