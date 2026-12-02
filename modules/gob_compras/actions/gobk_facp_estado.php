<?php
/**
 * facp_estado · Cambia el estado de una factura de proveedor (recibida).
 * Al marcar PAGADA:
 *  1) pagada_at = ahora.
 *  2) Movimiento de TESORERÍA tipo 'pago' REALIZADO por el total (idempotente:
 *     si ya existe un pago ligado a esta factura, no se duplica).
 *  3) Coste real de materiales a la obra (gob_coste_add origen 'factura_prov',
 *     importe = BASE sin IVA) SOLO si su pedido ligado NO imputó ya el coste al
 *     recibirse (se comprueba gob_costes origen 'pedido' + origen_id = pedido).
 *     Así el flujo OC recibida→facturada no cuenta dos veces la misma compra,
 *     y una factura sin pedido (o de pedido facturado sin recibir) sí imputa.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_facturas_proveedor.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];


// ── Degradación obligatoria: gob_facturas pertenece a gob_finanzas ───────────
// El botón va oculto en la vista; aquí se repite el probe server-side.
if (!gob_table_exists($pdo, 'gob_facturas')) {
    return ['ok' => false, 'type' => 'warning',
            'msg' => 'Las facturas de proveedor se registran en gob_facturas, tabla del módulo Control financiero (gob_finanzas), que no está instalado.'];
}

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));
$fac    = $id > 0 ? gob_fetch('gob_facturas', $id) : null;

if (!$fac || $fac['direccion'] !== 'recibida') return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
if (!isset(gobk_estados_factura()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($fac['estado'] === 'pagada') return ['ok' => false, 'msg' => 'La factura ya está pagada.', 'type' => 'error'];

try {
    if ($estado === 'pagada') {
        $pdo->prepare("UPDATE gob_facturas SET estado = 'pagada', pagada_at = " . gob_sql_now($pdo) . " WHERE id = ?")->execute([$id]);

        $prov = gob_fetch('gob_proveedores', (int)$fac['proveedor_id']);

        // 2) Tesorería: pago realizado (idempotente por factura_id + tipo).
        // gob_tesoreria también es de gob_finanzas: probe por robustez.
        $tesOk = false;
        if (gob_table_exists($pdo, 'gob_tesoreria')) {
            $st = $pdo->prepare("SELECT id FROM gob_tesoreria WHERE factura_id = ? AND tipo = 'pago' LIMIT 1");
            $st->execute([$id]);
            if (!$st->fetchColumn()) {
                $pdo->prepare("INSERT INTO gob_tesoreria (tipo, concepto, importe, fecha_prevista, fecha_real, estado, obra_id, factura_id)
                               VALUES ('pago', ?, ?, ?, ?, 'realizado', ?, ?)")
                    ->execute(['Pago factura ' . $fac['numero'] . ' · ' . ($prov['nombre'] ?? 'Proveedor'),
                               (float)$fac['total'],
                               $fac['vencimiento'] ?: $fac['fecha'],
                               date('Y-m-d'),
                               (int)$fac['obra_id'] ?: null,
                               $id]);
            }
            $tesOk = true;
        }

        // 3) Coste real SOLO si el pedido ligado no imputó ya al recibirse.
        // gob_costes es de gob_obras: probe en el chequeo y gob_coste_add de base
        // devuelve false SIN error si el módulo Obras falta.
        $costeImputado = false; $pedidoYaImputo = false;
        if ((int)$fac['obra_id'] > 0) {
            if ((int)$fac['pedido_id'] > 0 && gob_table_exists($pdo, 'gob_costes')) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM gob_costes WHERE origen = 'pedido' AND origen_id = ?");
                $st->execute([(int)$fac['pedido_id']]);
                $pedidoYaImputo = (int)$st->fetchColumn() > 0;
            }
            if (!$pedidoYaImputo) {
                $costeImputado = gob_coste_add($pdo, (int)$fac['obra_id'], 'materiales', 'factura_prov', $id,
                    'Factura ' . $fac['numero'] . ' · ' . ($prov['nombre'] ?? 'Proveedor'),
                    (float)$fac['base'], date('Y-m-d'));
            }
        }
        gob_audit('compras', 'gob_facturas', $id, 'pagar', 'estado', $fac['estado'], 'pagada');

        $msg  = 'Factura ' . $fac['numero'] . ' pagada' . ($tesOk ? ': movimiento de tesorería registrado.' : '.');
        $warn = false;
        if (!$tesOk) { $msg .= ' (pago no registrado: tabla gob_tesoreria no disponible)'; $warn = true; }
        if ($costeImputado) {
            $msg .= ' Coste de materiales (' . gob_money((float)$fac['base']) . ') imputado a la obra.';
        } elseif ((int)$fac['obra_id'] > 0 && $pedidoYaImputo) {
            $msg .= ' El coste ya lo imputó el pedido al recibirse: no se duplica.';
        } elseif ((int)$fac['obra_id'] > 0) {
            $msg .= ' (coste no imputado: módulo Obras no instalado)';
            $warn = true;
        } else {
            $msg .= ' Sin obra asociada: no se imputa coste.';
        }
        return ['ok' => true, 'msg' => $msg, 'type' => $warn ? 'warning' : 'success'];
    }

    $pdo->prepare('UPDATE gob_facturas SET estado = ? WHERE id = ?')->execute([$estado, $id]);
    gob_audit('compras', 'gob_facturas', $id, 'estado', 'estado', $fac['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Estado actualizado a ' . gobk_estados_factura()[$estado]['label'] . '.', 'type' => 'success'];
