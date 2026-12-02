<?php
/** ped_linea_save · Alta/edición de línea de pedido. Solo con el pedido en
 *  borrador/enviado (recibido/facturado ya trazaron coste). Si se elige
 *  material y el precio queda vacío, se consolida con go_precio_material
 *  (tarifa preferida → catálogo → histórico → banco; 0 si no hay dato real).
 *  Recalcula el importe del pedido tras guardar. */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pedido_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id    = (int)($_POST['id'] ?? 0);
$pedId = (int)($_POST['pedido_id'] ?? 0);
$ped   = $pedId > 0 ? go_fetch('go_pedidos', $pedId) : null;
if ($id > 0 && !$ped) {
    $linea = go_fetch('go_pedido_lineas', $id);
    if ($linea) { $pedId = (int)$linea['pedido_id']; $ped = go_fetch('go_pedidos', $pedId); }
}
if (!$ped) return ['ok' => false, 'msg' => 'Pedido no encontrado.', 'type' => 'error'];
if (!in_array($ped['estado'], ['borrador', 'enviado'], true)) {
    return ['ok' => false, 'msg' => 'Las líneas no se editan con el pedido ' . $ped['estado'] . '.', 'type' => 'error'];
}

$matId       = (int)($_POST['material_id'] ?? 0);
$mat         = $matId > 0 ? go_fetch('go_materiales', $matId) : null;
$descripcion = trim((string)($_POST['descripcion'] ?? ''));
if ($descripcion === '' && $mat) $descripcion = (string)$mat['nombre'];
$cantidad    = go_dec($_POST['cantidad'] ?? '');
$precio      = go_dec($_POST['precio'] ?? '');

$errors = [];
if ($descripcion === '') $errors['descripcion'] = 'Indica descripción o elige un material.';
if ($cantidad === null || $cantidad <= 0) $errors['cantidad'] = 'Cantidad mayor que 0.';
if ($precio !== null && $precio < 0) $errors['precio'] = 'El precio no puede ser negativo.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

// Precio vacío + material → precio consolidado del motor (con su fuente real)
if ($precio === null) {
    if ($mat) {
        $con = go_precio_material($pdo, $matId);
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
        $pdo->prepare('UPDATE go_pedido_lineas SET material_id=?, descripcion=?, cantidad=?, precio=?, importe=? WHERE id=? AND pedido_id=?')
            ->execute([$mat ? $matId : null, $descripcion, $cantidad, $precio, $importe, $id, $pedId]);
        go_audit('compras', 'go_pedido_lineas', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO go_pedido_lineas (pedido_id, material_id, descripcion, cantidad, precio, importe, recibido) VALUES (?,?,?,?,?,?,0)')
            ->execute([$pedId, $mat ? $matId : null, $descripcion, $cantidad, $precio, $importe]);
        $id = (int)$pdo->lastInsertId();
        go_audit('compras', 'go_pedido_lineas', $id, 'crear');
    }
    // Recalcular importe del pedido
    $pdo->prepare('UPDATE go_pedidos SET importe = (SELECT COALESCE(SUM(importe),0) FROM go_pedido_lineas WHERE pedido_id = ?) WHERE id = ?')
        ->execute([$pedId, $pedId]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'id' => $id, 'msg' => 'Línea guardada (' . go_money($importe) . ').', 'type' => 'success'];
