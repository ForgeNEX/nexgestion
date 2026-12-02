<?php
/** tarifa_export · Export de tarifas material×proveedor con variación % vs
 *  precio anterior del historial. Respeta los filtros del listado. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_tarifas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');

$where = '1=1'; $params = [];
$q = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (m.nombre LIKE ? OR m.codigo LIKE ? OR p.nombre LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
}
$prov = (int)($_POST['prov'] ?? $_GET['prov'] ?? 0);
if ($prov > 0) { $where .= ' AND t.proveedor_id = ?'; $params[] = $prov; }
$cat = (string)($_POST['cat'] ?? $_GET['cat'] ?? '');
if ($cat !== '') { $where .= ' AND m.categoria = ?'; $params[] = $cat; }

$st = $pdo->prepare("SELECT t.*, m.codigo, m.nombre AS material, m.categoria, p.nombre AS proveedor,
                            (SELECT h.precio_anterior FROM hue_tarifa_historial h WHERE h.tarifa_id = t.id ORDER BY h.id DESC LIMIT 1) AS precio_prev
                       FROM hue_tarifas t
                       JOIN hue_materiales m ON m.id = t.material_id
                       JOIN hue_proveedores p ON p.id = t.proveedor_id
                      WHERE $where ORDER BY m.codigo, p.nombre");
$st->execute($params);
$rows = array_map(function ($r) {
    $prev = $r['precio_prev'] !== null ? (float)$r['precio_prev'] : null;
    $var  = ($prev !== null && $prev > 0) ? ((((float)$r['precio'] - $prev) / $prev) * 100) : null;
    return [
        $r['codigo'],
        $r['material'],
        hue_categorias_material()[$r['categoria']]['label'] ?? $r['categoria'],
        $r['proveedor'],
        number_format((float)$r['precio'], 2, ',', '.') . ' €',
        hue_unidades()[$r['unidad']]['label'] ?? $r['unidad'],
        $var === null ? '—' : ($var > 0 ? '↑ +' : ($var < 0 ? '↓ ' : '')) . number_format($var, 1, ',', '.') . '%',
        (int)$r['preferido'] === 1 ? 'Sí' : 'No',
        hue_date_es(substr((string)$r['fecha_actualizacion'], 0, 10)),
    ];
}, $st->fetchAll());

hue_export_emit($fmt, 'tarifas_materiales', ['Código', 'Material', 'Categoría', 'Proveedor', 'Precio', 'Unidad', 'Variación', 'Preferido', 'Actualizada'], $rows,
    ['title' => 'Tarifas de materiales por proveedor', 'orientation' => 'landscape']);
return;
