<?php
/**
 * Exporta la lista de stock (CSV / Excel / PDF) respetando los filtros activos
 * del panel: search, estado_stock, categoria, ubicacion_id, proveedor_id, etiquetas[].
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__, 2) . '/proveedores/includes/export_helper.php';

$guard = inventario_action_bootstrap(__FILE__, ['inventario_panel.exportar'], ['POST']);
if (!$guard['ok']) return $guard;

$formato = strtolower(trim($_POST['formato'] ?? 'csv'));
$search  = trim($_POST['search'] ?? '');
$fStatus = trim($_POST['estado_stock'] ?? '');
$fCat    = trim($_POST['categoria'] ?? '');
$fProv   = (int)($_POST['proveedor_id'] ?? 0);
$fUbi    = (int)($_POST['ubicacion_id'] ?? 0);
$fEtiq   = array_filter(array_map('intval', (array)($_POST['etiquetas'] ?? [])));

$sqPpFav = "(SELECT producto_id,
              COALESCE(MAX(CASE WHEN favorito=1 THEN proveedor_id END), MIN(proveedor_id)) AS proveedor_id,
              COALESCE(MAX(CASE WHEN favorito=1 THEN stock_minimo  END), MIN(stock_minimo))  AS stock_minimo,
              COALESCE(MAX(CASE WHEN favorito=1 THEN precio_compra END), MIN(precio_compra)) AS precio_compra
           FROM prov_proveedor_producto
           WHERE disponibilidad != 'descatalogado'
           GROUP BY producto_id) pp_fav";

$where  = ['p.activo = 1'];
$params = [];
if ($search !== '') { $like = "%{$search}%"; $where[] = '(p.nombre LIKE ? OR p.codigo LIKE ?)'; array_push($params, $like, $like); }
if ($fCat !== '')   { $where[] = 'p.categoria = ?'; $params[] = $fCat; }
if ($fProv > 0)     { $where[] = 'COALESCE(s.proveedor_habitual_id, pp_fav.proveedor_id) = ?'; $params[] = $fProv; }
if ($fUbi > 0)      { $where[] = 's.ubicacion_id = ?'; $params[] = $fUbi; }
if ($fStatus === 'normal')       { $where[] = 'COALESCE(s.stock_actual,0) > COALESCE(s.stock_minimo,0) AND COALESCE(s.stock_minimo,0) > 0'; }
elseif ($fStatus === 'bajo')     { $where[] = 'COALESCE(s.stock_actual,0) <= COALESCE(s.stock_minimo,0) AND COALESCE(s.stock_actual,0) > 0 AND COALESCE(s.stock_minimo,0) > 0'; }
elseif ($fStatus === 'agotado')  { $where[] = 'COALESCE(s.stock_actual,0) <= 0 AND s.id IS NOT NULL'; }
elseif ($fStatus === 'sin_stock'){ $where[] = 's.id IS NULL'; }
if ($fEtiq) {
    $ph = implode(',', array_fill(0, count($fEtiq), '?'));
    $where[] = "p.id IN (SELECT producto_id FROM prov_producto_etiquetas WHERE etiqueta_id IN ({$ph}))";
    foreach ($fEtiq as $e) $params[] = $e;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

try {
    $st = $pdo->prepare(
        "SELECT p.nombre, p.codigo, p.categoria,
                u.nombre AS ubicacion, pv.nombre AS proveedor,
                COALESCE(s.stock_actual, 0) AS stock_actual,
                COALESCE(s.stock_minimo, COALESCE(pp_fav.stock_minimo, 0)) AS stock_minimo,
                s.stock_maximo,
                COALESCE(pp.precio_compra, pp_fav.precio_compra) AS precio_coste,
                CASE WHEN s.id IS NULL THEN 1 ELSE 0 END AS sin_stock
         FROM prov_productos p
         LEFT JOIN inv_stock s ON s.producto_id = p.id
         LEFT JOIN {$sqPpFav} ON pp_fav.producto_id = p.id
         LEFT JOIN inv_ubicaciones u ON u.id = s.ubicacion_id
         LEFT JOIN prov_proveedores pv ON pv.id = COALESCE(s.proveedor_habitual_id, pp_fav.proveedor_id)
         LEFT JOIN prov_proveedor_producto pp ON pp.producto_id = p.id AND pp.proveedor_id = COALESCE(s.proveedor_habitual_id, pp_fav.proveedor_id)
         {$whereSql}
         ORDER BY p.nombre ASC LIMIT 10000"
    );
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al exportar el stock.'];
}

$filas = [];
foreach ($rows as $r) {
    $actual = (float)$r['stock_actual'];
    $min    = (float)$r['stock_minimo'];
    $estado = $r['sin_stock'] ? 'Sin ficha de stock' : ($actual <= 0 ? 'Agotado' : ($min > 0 && $actual <= $min ? 'Bajo mínimo' : 'Normal'));
    $valor  = $r['precio_coste'] !== null ? $actual * (float)$r['precio_coste'] : null;
    $filas[] = [
        $r['nombre'],
        $r['codigo'] ?? '',
        $r['categoria'] ?? '',
        $r['ubicacion'] ?? '',
        $r['proveedor'] ?? '',
        number_format($actual, 2, ',', '.'),
        number_format($min, 2, ',', '.'),
        $r['stock_maximo'] !== null ? number_format((float)$r['stock_maximo'], 2, ',', '.') : '',
        $estado,
        $valor !== null ? number_format($valor, 2, ',', '.') : '',
    ];
}

nx_export_emit($formato, 'Inventario · Stock actual',
    ['Producto', 'Código', 'Categoría', 'Ubicación', 'Proveedor habitual', 'Stock actual', 'Mínimo', 'Máximo', 'Estado', 'Valor estimado (€)'],
    $filas, 'inventario_stock', 'Filtros activos aplicados');
