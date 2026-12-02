<?php
/**
 * Exporta el catálogo de productos (CSV / Excel / PDF) respetando los filtros
 * activos: search, proveedor_id, categoria, disponibilidad, precio_min/max, etiquetas[].
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_productos.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/export_helper.php';

$formato = strtolower(trim($_POST['formato'] ?? 'csv'));
$search  = trim($_POST['search'] ?? '');
$fProv   = (int)($_POST['proveedor_id'] ?? 0);
$fDisp   = trim($_POST['disponibilidad'] ?? '');
$fCat    = trim($_POST['categoria'] ?? '');
$fPMin   = trim($_POST['precio_min'] ?? '');
$fPMax   = trim($_POST['precio_max'] ?? '');
$fEtiq   = array_filter(array_map('intval', (array)($_POST['etiquetas'] ?? [])));

$where  = ['p.activo = 1'];
$params = [];
if ($search !== '') { $like = "%{$search}%"; $where[] = '(p.nombre LIKE ? OR p.codigo LIKE ? OR p.descripcion LIKE ?)'; array_push($params, $like, $like, $like); }
if ($fProv > 0)     { $where[] = 'pp.proveedor_id = ?'; $params[] = $fProv; }
if ($fDisp !== '')  { $where[] = 'pp.disponibilidad = ?'; $params[] = $fDisp; }
if ($fCat !== '')   { $where[] = 'p.categoria = ?'; $params[] = $fCat; }
if ($fPMin !== '')  { $where[] = 'pp.precio_compra >= ?'; $params[] = (float)$fPMin; }
if ($fPMax !== '')  { $where[] = 'pp.precio_compra <= ?'; $params[] = (float)$fPMax; }
if ($fEtiq) {
    $ph = implode(',', array_fill(0, count($fEtiq), '?'));
    $where[] = "p.id IN (SELECT producto_id FROM prov_producto_etiquetas WHERE etiqueta_id IN ({$ph}))";
    foreach ($fEtiq as $e) $params[] = $e;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

try {
    $st = $pdo->prepare(
        "SELECT p.id prod_id, p.codigo, p.nombre prod_nombre, p.categoria, p.unidad_medida,
                pr.nombre prov_nombre, pp.precio_compra, pp.moneda, pp.disponibilidad,
                pp.stock_minimo, pp.ultima_actualizacion_precio
         FROM prov_productos p
         LEFT JOIN prov_proveedor_producto pp ON pp.producto_id = p.id
         LEFT JOIN prov_proveedores pr ON pr.id = pp.proveedor_id
         {$whereSql}
         ORDER BY p.nombre, pr.nombre LIMIT 10000"
    );
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $etiquetasProd = [];
    if ($rows) {
        $prodIds = implode(',', array_unique(array_map(fn($r) => (int)$r['prod_id'], $rows)));
        foreach ($pdo->query("SELECT pe.producto_id, e.nombre FROM prov_producto_etiquetas pe JOIN prov_etiquetas e ON e.id = pe.etiqueta_id WHERE pe.producto_id IN ({$prodIds})")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $etiquetasProd[(int)$r['producto_id']][] = $r['nombre'];
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al exportar el catálogo.'];
}

$dispLabels = ['disponible' => 'Disponible', 'no_disponible' => 'No disponible', 'descatalogado' => 'Descatalogado'];
$filas = [];
foreach ($rows as $r) {
    $filas[] = [
        $r['codigo'] ?? '',
        $r['prod_nombre'],
        $r['categoria'] ?? '',
        $r['prov_nombre'] ?? 'Sin proveedor',
        $r['precio_compra'] !== null ? number_format((float)$r['precio_compra'], 2, ',', '.') : '',
        $r['moneda'] ?? '',
        $r['disponibilidad'] !== null ? ($dispLabels[$r['disponibilidad']] ?? $r['disponibilidad']) : '',
        $r['stock_minimo'] !== null ? number_format((float)$r['stock_minimo'], 2, ',', '.') : '',
        $r['ultima_actualizacion_precio'] ? substr((string)$r['ultima_actualizacion_precio'], 0, 10) : '',
        implode(', ', $etiquetasProd[(int)$r['prod_id']] ?? []),
    ];
}

nx_export_emit($formato, 'Catálogo de productos',
    ['Código', 'Producto', 'Categoría', 'Proveedor', 'Precio compra', 'Moneda', 'Disponibilidad', 'Stock mínimo', 'Últ. precio', 'Etiquetas'],
    $filas, 'catalogo_productos', 'Filtros activos aplicados');
