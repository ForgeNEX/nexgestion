<?php
/** ped_save · Crea un pedido de compra en borrador (numeración OC automática)
 *  o edita la cabecera (proveedor/obra/fecha) mientras esté en borrador/enviado.
 *  Devuelve {ok, id} para que el modal abra el detalle. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_pedidos.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$provId = (int)($_POST['proveedor_id'] ?? 0);
$fecha  = trim((string)($_POST['fecha'] ?? ''));
$obraId = (int)($_POST['obra_id'] ?? 0);
$errors = [];
if ($provId <= 0 || !hue_fetch('hue_proveedores', $provId)) $errors['proveedor_id'] = 'Elige un proveedor.';
if ($fecha === '' || !strtotime($fecha)) $errors['fecha'] = 'Indica una fecha válida.';
if ($obraId > 0 && !hue_fetch('hue_obras', $obraId)) $obraId = 0;
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $ped = hue_fetch('hue_pedidos', $id);
        if (!$ped) return ['ok' => false, 'msg' => 'Pedido no encontrado.', 'type' => 'error'];
        if (!in_array($ped['estado'], ['borrador', 'enviado'], true)) {
            return ['ok' => false, 'msg' => 'La cabecera no se edita en estado ' . $ped['estado'] . ' (coste ya trazado).', 'type' => 'error'];
        }
        $pdo->prepare('UPDATE hue_pedidos SET proveedor_id=?, obra_id=?, fecha=? WHERE id=?')
            ->execute([$provId, $obraId ?: null, $fecha, $id]);
        hue_audit('compras', 'hue_pedidos', $id, 'editar');
    } else {
        $numero = hue_next_number($pdo, 'OC');
        $pdo->prepare("INSERT INTO hue_pedidos (numero, proveedor_id, obra_id, origen, estado, importe, fecha) VALUES (?,?,?,?, 'borrador', 0, ?)")
            ->execute([$numero, $provId, $obraId ?: null, 'manual', $fecha]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('compras', 'hue_pedidos', $id, 'crear', 'numero', null, $numero);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'id' => $id, 'msg' => 'Pedido guardado.', 'type' => 'success'];
