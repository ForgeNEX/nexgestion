<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar', 'proveedores_productos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
$provId       = (int)($_POST['proveedor_id'] ?? 0);
$prodId       = (int)($_POST['producto_id'] ?? 0);
$prodNombre   = trim($_POST['producto_nombre'] ?? '');
$prodCodigo   = trim($_POST['producto_codigo'] ?? '');
$categoria    = trim($_POST['categoria'] ?? '');
$stockMin     = isset($_POST['stock_minimo']) && $_POST['stock_minimo'] !== '' ? (float)$_POST['stock_minimo'] : null;
$precio       = isset($_POST['precio_compra']) && $_POST['precio_compra'] !== '' ? (float)$_POST['precio_compra'] : null;
$moneda       = trim($_POST['moneda'] ?? 'EUR');
$plazo        = isset($_POST['plazo_entrega_dias']) && $_POST['plazo_entrega_dias'] !== '' ? (int)$_POST['plazo_entrega_dias'] : null;
$disp         = trim($_POST['disponibilidad'] ?? 'disponible');
$notas        = trim($_POST['notas_especiales'] ?? '');
$descuentos   = (array)($_POST['descuentos'] ?? []);

if (!in_array($disp, ['disponible','no_disponible','descatalogado'], true)) $disp = 'disponible';

$unidad      = trim($_POST['unidad_medida'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');

try {
    // Crear producto nuevo si no hay ID (con todos los campos del formulario)
    if ($prodId <= 0 && $prodNombre !== '') {
        $st = $pdo->prepare('INSERT INTO prov_productos (codigo, nombre, descripcion, categoria, unidad_medida, activo) VALUES (?,?,?,?,?,1)');
        $st->execute([
            $prodCodigo !== '' ? $prodCodigo : null,
            mb_substr($prodNombre, 0, 200),
            $descripcion !== '' ? $descripcion : null,
            $categoria !== '' ? mb_substr($categoria, 0, 100) : null,
            $unidad !== '' ? mb_substr($unidad, 0, 30) : null,
        ]);
        $prodId = (int)$pdo->lastInsertId();
    }
    if ($prodId <= 0) return ['ok' => false, 'error' => 'Selecciona o crea un producto.'];

    // El enlace a proveedor es opcional: sin proveedor el producto queda en el catálogo
    if ($provId <= 0) {
        return ['ok' => true, 'message' => 'Producto añadido al catálogo (sin proveedor). Puedes enlazarlo a un proveedor más tarde desde esta misma pantalla.', 'producto_id' => $prodId];
    }

    // Precio previo de la relación (si ya existía) para el historial
    $precioPrevio = null;
    $relExistia   = false;
    try {
        $st = $pdo->prepare('SELECT precio_compra FROM prov_proveedor_producto WHERE proveedor_id=? AND producto_id=? LIMIT 1');
        $st->execute([$provId, $prodId]);
        $__prev = $st->fetch(PDO::FETCH_ASSOC);
        if ($__prev !== false) {
            $relExistia   = true;
            $precioPrevio = $__prev['precio_compra'] !== null ? (float)$__prev['precio_compra'] : null;
        }
    } catch (Throwable $__e) {}

    $drvUp = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($drvUp === 'mysql') {
        $st = $pdo->prepare('INSERT INTO prov_proveedor_producto (proveedor_id, producto_id, precio_compra, moneda, stock_minimo, plazo_entrega_dias, disponibilidad, ultima_actualizacion_precio, notas_especiales) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE precio_compra=VALUES(precio_compra), moneda=VALUES(moneda), stock_minimo=VALUES(stock_minimo), plazo_entrega_dias=VALUES(plazo_entrega_dias), disponibilidad=VALUES(disponibilidad), ultima_actualizacion_precio=VALUES(ultima_actualizacion_precio), notas_especiales=VALUES(notas_especiales)');
    } else {
        $st = $pdo->prepare('INSERT INTO prov_proveedor_producto (proveedor_id, producto_id, precio_compra, moneda, stock_minimo, plazo_entrega_dias, disponibilidad, ultima_actualizacion_precio, notas_especiales) VALUES (?,?,?,?,?,?,?,?,?) ON CONFLICT(proveedor_id, producto_id) DO UPDATE SET precio_compra=excluded.precio_compra, moneda=excluded.moneda, stock_minimo=excluded.stock_minimo, plazo_entrega_dias=excluded.plazo_entrega_dias, disponibilidad=excluded.disponibilidad, ultima_actualizacion_precio=excluded.ultima_actualizacion_precio, notas_especiales=excluded.notas_especiales');
    }
    $st->execute([$provId, $prodId, $precio, mb_substr($moneda,0,10), $stockMin, $plazo, $disp, $precio !== null ? date('Y-m-d H:i:s') : null, $notas !== '' ? $notas : null]);
    // Actualizar categoria en producto si se envió
    if ($categoria !== '') {
        try { $pdo->prepare('UPDATE prov_productos SET categoria=? WHERE id=?')->execute([mb_substr($categoria,0,100), $prodId]); } catch (Throwable $__e) {}
    }

    $ppId = (int)($pdo->lastInsertId() ?: 0);
    if ($ppId === 0) {
        $st = $pdo->prepare('SELECT id FROM prov_proveedor_producto WHERE proveedor_id=? AND producto_id=?');
        $st->execute([$provId, $prodId]);
        $ppId = (int)$st->fetchColumn();
    }

    // Registrar en historial de precios si hay precio y es nuevo o ha cambiado
    $precioCambio = !$relExistia || $precioPrevio === null || abs($precio - $precioPrevio) >= 0.00001;
    if ($precio !== null && $ppId > 0 && $precioCambio) {
        $__uid  = (int)($_SESSION['user_id'] ?? 0);
        $__unom = '';
        try {
            $__stU = $pdo->prepare('SELECT nombre FROM usuarios WHERE id = ? LIMIT 1');
            $__stU->execute([$__uid]);
            $__unom = (string)($__stU->fetchColumn() ?: '');
        } catch (Throwable $__e) {}
        if ($__unom === '') $__unom = $__uid > 0 ? 'Usuario #' . $__uid : 'Sistema';
        $st = $pdo->prepare('INSERT INTO prov_historial_precios (proveedor_producto_id, precio, precio_anterior, moneda, fecha_registro, fecha_cambio, usuario_id, usuario_nombre) VALUES (?,?,?,?,?,?,?,?)');
        $st->execute([$ppId, $precio, $precioPrevio, mb_substr($moneda,0,10), date('Y-m-d'), date('Y-m-d H:i:s'), $__uid ?: null, $__unom]);
    }

    // Guardar descuentos por volumen
    if ($ppId > 0 && !empty($descuentos)) {
        $pdo->prepare('DELETE FROM prov_descuentos_volumen WHERE proveedor_producto_id=?')->execute([$ppId]);
        $ins = $pdo->prepare('INSERT INTO prov_descuentos_volumen (proveedor_producto_id, cantidad_minima, descuento_porcentaje) VALUES (?,?,?)');
        foreach ($descuentos as $d) {
            $qty  = (float)($d['cantidad'] ?? 0);
            $desc = (float)($d['descuento'] ?? 0);
            if ($qty > 0 && $desc >= 0) {
                $ins->execute([$ppId, $qty, $desc]);
            }
        }
    }

    // Guardar campos personalizados de sección productos
    if ($ppId > 0) {
        try {
            $__st = $pdo->prepare('SELECT id FROM prov_section_cf WHERE seccion = ?');
            $__st->execute(['productos']);
            $__cfs = $__st->fetchAll(PDO::FETCH_ASSOC);
            $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            foreach ($__cfs as $__cf) {
                $__key = 'scfv_' . (int)$__cf['id'];
                $__val = trim($_POST[$__key] ?? '');
                if ($__drv === 'mysql') {
                    $pdo->prepare('INSERT INTO prov_scf_item_vals (seccion, entity_id, cf_id, valor) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)')
                        ->execute(['productos', $ppId, (int)$__cf['id'], $__val !== '' ? $__val : null]);
                } else {
                    $pdo->prepare('INSERT OR REPLACE INTO prov_scf_item_vals (seccion, entity_id, cf_id, valor) VALUES (?,?,?,?)')
                        ->execute(['productos', $ppId, (int)$__cf['id'], $__val !== '' ? $__val : null]);
                }
            }
        } catch (Throwable $__e) {}
    }

    return ['ok' => true, 'message' => 'Producto añadido al proveedor.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al añadir el producto: ' . $e->getMessage()];
}
