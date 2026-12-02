<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = inventario_action_bootstrap(__FILE__, ['inventario_escanear.ver'], ['GET']);
if (!$guard['ok']) {
    inventario_action_emit_json((int)($guard['http_status'] ?? 403), $guard);
}

header('Content-Type: application/json; charset=utf-8');

$barcode = trim($_GET['barcode'] ?? '');
$search  = trim($_GET['search']  ?? '');

// Subquery: proveedor preferido del catálogo (favorito > primero disponible)
$sqFav = "(SELECT producto_id,
              COALESCE(MAX(CASE WHEN favorito=1 THEN proveedor_id END), MIN(proveedor_id)) AS proveedor_id,
              COALESCE(MAX(CASE WHEN favorito=1 THEN precio_compra END), MIN(precio_compra)) AS precio_compra,
              COALESCE(MAX(CASE WHEN favorito=1 THEN stock_minimo  END), MIN(stock_minimo))  AS stock_minimo
           FROM prov_proveedor_producto
           WHERE disponibilidad != 'descatalogado'
           GROUP BY producto_id) pp_fav";

$baseSelect = "SELECT p.id, p.nombre, p.codigo, p.categoria, p.unidad_medida,
                      COALESCE(s.stock_actual, 0) AS stock_actual,
                      COALESCE(s.stock_minimo, COALESCE(pp_fav.stock_minimo, 0)) AS stock_minimo,
                      s.stock_maximo,
                      COALESCE(s.proveedor_habitual_id, pp_fav.proveedor_id) AS proveedor_habitual_id,
                      pv.nombre  AS proveedor_nombre,
                      COALESCE(pp.precio_compra, pp_fav.precio_compra) AS precio_coste,
                      CASE WHEN s.id IS NULL THEN 1 ELSE 0 END AS sin_stock
               FROM prov_productos p
               LEFT JOIN inv_stock s ON s.producto_id = p.id
               LEFT JOIN $sqFav ON pp_fav.producto_id = p.id
               LEFT JOIN prov_proveedores pv ON pv.id = COALESCE(s.proveedor_habitual_id, pp_fav.proveedor_id)
               LEFT JOIN prov_proveedor_producto pp
                      ON pp.producto_id = p.id
                     AND pp.proveedor_id = COALESCE(s.proveedor_habitual_id, pp_fav.proveedor_id)";

try {
    if ($barcode !== '') {
        // Búsqueda por código exacto primero, luego parcial
        $st = $pdo->prepare("$baseSelect WHERE p.activo = 1 AND p.codigo = ? LIMIT 1");
        $st->execute([$barcode]);
        $prod = $st->fetch(PDO::FETCH_ASSOC);

        if (!$prod) {
            // Intento parcial (a veces el lector añade/quita dígitos de check)
            $st = $pdo->prepare("$baseSelect WHERE p.activo = 1 AND p.codigo LIKE ? LIMIT 1");
            $st->execute(['%' . $barcode . '%']);
            $prod = $st->fetch(PDO::FETCH_ASSOC);
        }

        if (!$prod) {
            echo json_encode(['ok' => false, 'error' => "Código no encontrado en el catálogo: $barcode"]);
            return;
        }
        echo json_encode(['ok' => true, 'producto' => $prod]);

    } elseif ($search !== '') {
        // Búsqueda por nombre o código para la pestaña manual (devuelve lista)
        $like = '%' . $search . '%';
        $st = $pdo->prepare("$baseSelect WHERE p.activo = 1 AND (p.nombre LIKE ? OR p.codigo LIKE ?) ORDER BY p.nombre LIMIT 12");
        $st->execute([$like, $like]);
        $lista = $st->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'lista' => $lista]);

    } else {
        echo json_encode(['ok' => false, 'error' => 'Parámetro barcode o search requerido.']);
    }
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'Error al buscar el producto.']);
}
return;
