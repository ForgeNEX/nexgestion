<?php
/**
 * ped_estado · Transición de estado del pedido con máquina de estados:
 *   borrador → enviado
 *   enviado  → recibido | facturado   (facturado sin recibir: caso OC real)
 *   recibido → facturado
 * Al pasar a RECIBIDO: fija recibido_at, marca las líneas recibidas e imputa el
 * coste de materiales a la obra con go_coste_add (origen 'pedido', origen_id =
 * id del pedido) — IDEMPOTENTE: repetir la recepción no duplica el coste.
 * Al pasar a FACTURADO: NO se imputa coste aquí. Si el pedido nunca se recibió,
 * el coste real lo imputará la factura recibida al marcarse pagada (facp_estado
 * comprueba go_costes origen 'pedido' antes de imputar) — evita doble conteo.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pedidos.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));
$ped    = $id > 0 ? go_fetch('go_pedidos', $id) : null;

if (!$ped) return ['ok' => false, 'msg' => 'Pedido no encontrado.', 'type' => 'error'];
if (!isset(go_estados_pedido()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

$transiciones = [
    'borrador'  => ['enviado'],
    'enviado'   => ['recibido', 'facturado'],
    'recibido'  => ['facturado'],
    'facturado' => [],
];
if (!in_array($estado, $transiciones[$ped['estado']] ?? [], true)) {
    return ['ok' => false, 'msg' => 'Transición no permitida: ' . (go_estados_pedido()[$ped['estado']]['label'] ?? $ped['estado'])
        . ' → ' . go_estados_pedido()[$estado]['label'] . '.', 'type' => 'error'];
}

try {
    if ($estado === 'recibido') {
        $pdo->prepare("UPDATE go_pedidos SET estado = 'recibido', recibido_at = " . go_sql_now($pdo) . " WHERE id = ?")->execute([$id]);
        $pdo->prepare('UPDATE go_pedido_lineas SET recibido = 1 WHERE pedido_id = ?')->execute([$id]);

        // Imputación del coste real de materiales (idempotente por origen+origen_id)
        if ((int)$ped['obra_id'] > 0) {
            $prov = go_fetch('go_proveedores', (int)$ped['proveedor_id']);
            go_coste_add($pdo, (int)$ped['obra_id'], 'materiales', 'pedido', $id,
                'Pedido ' . $ped['numero'] . ' · ' . ($prov['nombre'] ?? 'Proveedor'),
                (float)$ped['importe'], date('Y-m-d'));
        }
    } else {
        // enviado / facturado: solo cambia el estado (facturado NUNCA imputa aquí;
        // si no hubo recepción, lo hará la factura recibida al pagarse)
        $pdo->prepare('UPDATE go_pedidos SET estado = ? WHERE id = ?')->execute([$estado, $id]);
    }
    go_audit('compras', 'go_pedidos', $id, 'estado', 'estado', $ped['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

$msg = 'Pedido ' . $ped['numero'] . ' → ' . go_estados_pedido()[$estado]['label'] . '.';
if ($estado === 'recibido') {
    $msg .= (int)$ped['obra_id'] > 0
        ? ' Coste de materiales (' . go_money((float)$ped['importe']) . ') imputado a la obra.'
        : ' Sin obra asociada: no se imputa coste.';
} elseif ($estado === 'facturado' && empty($ped['recibido_at'])) {
    $msg .= ' Sin recepción: el coste lo imputará la factura recibida al pagarse.';
}
return ['ok' => true, 'msg' => $msg, 'type' => 'success'];
