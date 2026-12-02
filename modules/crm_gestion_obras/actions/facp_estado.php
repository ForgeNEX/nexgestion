<?php
/**
 * facp_estado · Cambia el estado de una factura de proveedor (recibida).
 * Al marcar PAGADA:
 *  1) pagada_at = ahora.
 *  2) Movimiento de TESORERÍA tipo 'pago' REALIZADO por el total (idempotente:
 *     si ya existe un pago ligado a esta factura, no se duplica).
 *  3) Coste real de materiales a la obra (go_coste_add origen 'factura_prov',
 *     importe = BASE sin IVA) SOLO si su pedido ligado NO imputó ya el coste al
 *     recibirse (se comprueba go_costes origen 'pedido' + origen_id = pedido).
 *     Así el flujo OC recibida→facturada no cuenta dos veces la misma compra,
 *     y una factura sin pedido (o de pedido facturado sin recibir) sí imputa.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_facturas_proveedor.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));
$fac    = $id > 0 ? go_fetch('go_facturas', $id) : null;

if (!$fac || $fac['direccion'] !== 'recibida') return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
if (!isset(go_estados_factura()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($fac['estado'] === 'pagada') return ['ok' => false, 'msg' => 'La factura ya está pagada.', 'type' => 'error'];

try {
    if ($estado === 'pagada') {
        $pdo->prepare("UPDATE go_facturas SET estado = 'pagada', pagada_at = " . go_sql_now($pdo) . " WHERE id = ?")->execute([$id]);

        $prov = go_fetch('go_proveedores', (int)$fac['proveedor_id']);

        // 2) Tesorería: pago realizado (idempotente por factura_id + tipo)
        $st = $pdo->prepare("SELECT id FROM go_tesoreria WHERE factura_id = ? AND tipo = 'pago' LIMIT 1");
        $st->execute([$id]);
        if (!$st->fetchColumn()) {
            $pdo->prepare("INSERT INTO go_tesoreria (tipo, concepto, importe, fecha_prevista, fecha_real, estado, obra_id, factura_id)
                           VALUES ('pago', ?, ?, ?, ?, 'realizado', ?, ?)")
                ->execute(['Pago factura ' . $fac['numero'] . ' · ' . ($prov['nombre'] ?? 'Proveedor'),
                           (float)$fac['total'],
                           $fac['vencimiento'] ?: $fac['fecha'],
                           date('Y-m-d'),
                           (int)$fac['obra_id'] ?: null,
                           $id]);
        }

        // 3) Coste real SOLO si el pedido ligado no imputó ya al recibirse
        $costeImputado = false;
        if ((int)$fac['obra_id'] > 0) {
            $pedidoYaImputo = false;
            if ((int)$fac['pedido_id'] > 0) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM go_costes WHERE origen = 'pedido' AND origen_id = ?");
                $st->execute([(int)$fac['pedido_id']]);
                $pedidoYaImputo = (int)$st->fetchColumn() > 0;
            }
            if (!$pedidoYaImputo) {
                go_coste_add($pdo, (int)$fac['obra_id'], 'materiales', 'factura_prov', $id,
                    'Factura ' . $fac['numero'] . ' · ' . ($prov['nombre'] ?? 'Proveedor'),
                    (float)$fac['base'], date('Y-m-d'));
                $costeImputado = true;
            }
        }
        go_audit('compras', 'go_facturas', $id, 'pagar', 'estado', $fac['estado'], 'pagada');

        $msg = 'Factura ' . $fac['numero'] . ' pagada: movimiento de tesorería registrado.';
        if ($costeImputado) $msg .= ' Coste de materiales (' . go_money((float)$fac['base']) . ') imputado a la obra.';
        elseif ((int)$fac['obra_id'] > 0) $msg .= ' El coste ya lo imputó el pedido al recibirse: no se duplica.';
        else $msg .= ' Sin obra asociada: no se imputa coste.';
        return ['ok' => true, 'msg' => $msg, 'type' => 'success'];
    }

    $pdo->prepare('UPDATE go_facturas SET estado = ? WHERE id = ?')->execute([$estado, $id]);
    go_audit('compras', 'go_facturas', $id, 'estado', 'estado', $fac['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Estado actualizado a ' . go_estados_factura()[$estado]['label'] . '.', 'type' => 'success'];
