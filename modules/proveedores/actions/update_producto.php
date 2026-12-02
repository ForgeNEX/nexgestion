<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_productos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
$ppId   = (int)($_POST['pp_id'] ?? 0);
$precio = isset($_POST['precio_compra']) && $_POST['precio_compra'] !== '' ? (float)$_POST['precio_compra'] : null;
$moneda = trim($_POST['moneda'] ?? 'EUR');
$stock  = isset($_POST['stock_minimo']) && $_POST['stock_minimo'] !== '' ? (float)$_POST['stock_minimo'] : null;
$plazo  = isset($_POST['plazo_entrega_dias']) && $_POST['plazo_entrega_dias'] !== '' ? (int)$_POST['plazo_entrega_dias'] : null;
$disp   = trim($_POST['disponibilidad'] ?? 'disponible');
$notas  = trim($_POST['notas_especiales'] ?? '');

if ($ppId <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
if (!in_array($disp, ['disponible','no_disponible','descatalogado'], true)) $disp = 'disponible';

try {
    // Verificar que la relación existe y capturar el precio previo
    $st = $pdo->prepare('SELECT precio_compra FROM prov_proveedor_producto WHERE id = ? LIMIT 1');
    $st->execute([$ppId]);
    $__prev = $st->fetch(PDO::FETCH_ASSOC);
    if ($__prev === false) return ['ok' => false, 'error' => 'Relación proveedor-producto no encontrada.'];
    $precioPrevio = $__prev['precio_compra'] !== null ? (float)$__prev['precio_compra'] : null;

    $st = $pdo->prepare('UPDATE prov_proveedor_producto SET precio_compra=?, moneda=?, stock_minimo=?, plazo_entrega_dias=?, disponibilidad=?, notas_especiales=?, ultima_actualizacion_precio=? WHERE id=?');
    $st->execute([$precio, mb_substr($moneda,0,10), $stock, $plazo, $disp, $notas !== '' ? $notas : null, $precio !== null ? date('Y-m-d H:i:s') : null, $ppId]);

    if ($precio !== null && ($precioPrevio === null || abs($precio - $precioPrevio) >= 0.00001)) {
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
    return ['ok' => true, 'message' => 'Producto actualizado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al actualizar el producto.'];
}
