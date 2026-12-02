<?php
/** ped_linea_save · Alta/edición de línea de pedido. Solo con el pedido en
 *  borrador/enviado (recibido/facturado ya trazaron coste). Si se elige
 *  material y el precio queda vacío, se consolida con hue_precio_material
 *  (tarifa preferida → catálogo → histórico → banco; 0 si no hay dato real).
 *  Recalcula el importe del pedido tras guardar. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_pedido_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id    = (int)($_POST['id'] ?? 0);
$pedId = (int)($_POST['pedido_id'] ?? 0);
$ped   = $pedId > 0 ? hue_fetch('hue_pedidos', $pedId) : null;
if ($id > 0 && !$ped) {
    $linea = hue_fetch('hue_pedido_lineas', $id);
    if ($linea) { $pedId = (int)$linea['pedido_id']; $ped = hue_fetch('hue_pedidos', $pedId); }
}
if (!$ped) return ['ok' => false, 'msg' => 'Pedido no encontrado.', 'type' => 'error'];
if (!in_array($ped['estado'], ['borrador', 'enviado'], true)) {
    return ['ok' => false, 'msg' => 'Las líneas no se editan con el pedido ' . $ped['estado'] . '.', 'type' => 'error'];
}

$matId       = (int)($_POST['material_id'] ?? 0);
$mat         = $matId > 0 ? hue_fetch('hue_materiales', $matId) : null;
$descripcion = trim((string)($_POST['descripcion'] ?? ''));
if ($descripcion === '' && $mat) $descripcion = (string)$mat['nombre'];
$cantidad    = hue_dec($_POST['cantidad'] ?? '');
$precio      = hue_dec($_POST['precio'] ?? '');

$errors = [];
if ($descripcion === '') $errors['descripcion'] = 'Indica descripción o elige un material.';
if ($cantidad === null || $cantidad <= 0) $errors['cantidad'] = 'Cantidad mayor que 0.';
if ($precio !== null && $precio < 0) $errors['precio'] = 'El precio no puede ser negativo.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

// Precio vacío + material → precio consolidado del motor (con su fuente real)
if ($precio === null) {
    if ($mat) {
        $con = hue_precio_material($pdo, $matId);
        $precio = (float)$con['precio']; // 0 y fuente 'manual' si no hay dato real
    } else {
        $precio = 0.0;
    }
}
$cantidad = round((float)$cantidad, 2);
$precio   = round((float)$precio, 2);
$importe  = round($cantidad * $precio, 2);

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE hue_pedido_lineas SET material_id=?, descripcion=?, cantidad=?, precio=?, importe=? WHERE id=? AND pedido_id=?')
            ->execute([$mat ? $matId : null, $descripcion, $cantidad, $precio, $importe, $id, $pedId]);
        hue_audit('compras', 'hue_pedido_lineas', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO hue_pedido_lineas (pedido_id, material_id, descripcion, cantidad, precio, importe, recibido) VALUES (?,?,?,?,?,?,0)')
            ->execute([$pedId, $mat ? $matId : null, $descripcion, $cantidad, $precio, $importe]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('compras', 'hue_pedido_lineas', $id, 'crear');
    }
    // Recalcular importe del pedido
    $pdo->prepare('UPDATE hue_pedidos SET importe = (SELECT COALESCE(SUM(importe),0) FROM hue_pedido_lineas WHERE pedido_id = ?) WHERE id = ?')
        ->execute([$pedId, $pedId]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'id' => $id, 'msg' => 'Línea guardada (' . hue_money($importe) . ').', 'type' => 'success'];
