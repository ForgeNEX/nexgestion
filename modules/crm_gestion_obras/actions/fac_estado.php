<?php
/**
 * fac_estado · Cambia el estado de una factura (emitida | pagada | vencida).
 * El estado 'rectificada' NO se pone desde aquí: solo lo asigna fac_rectificar.
 *
 * Integraciones al marcar PAGADA:
 *  - pagada_at = ahora.
 *  - RECIBIDA con obra → imputa coste real go_coste_add(obra,'materiales',
 *    origen 'factura_prov', origen_id = id de la factura, importe = BASE)
 *    SALVO que la factura venga de un pedido (pedido_id) que YA imputó su
 *    coste al recibirse (existe go_costes origen='pedido' origen_id=pedido):
 *    en ese caso NO se re-imputa nada — evita la DOBLE imputación del mismo
 *    material (una vez por la recepción del pedido y otra por su factura).
 *    Además registra/actualiza el PAGO realizado en tesorería.
 *  - EMITIDA → cobro realizado en tesorería: si la factura ya tenía su
 *    movimiento previsto (lo crean cert_facturar o tes_save) se actualiza a
 *    'realizado' con fecha_real hoy; si no existía, se crea directamente.
 *
 * Al salir de PAGADA (volver a emitida/vencida) se revierte el rastro:
 * pagada_at NULL, el movimiento de tesorería vuelve a 'previsto' y se retira
 * el coste imputado por ESTA factura (origen 'factura_prov'; el del pedido,
 * si lo hubo, no se toca porque pertenece a la recepción, no al pago).
 *
 * Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_facturas.editar'], ['POST']);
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

if (!$fac) return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
if (!isset(go_estados_factura()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($estado === 'rectificada') {
    return ['ok' => false, 'msg' => 'Usa la acción Rectificar: crea la factura R- negativa ligada.', 'type' => 'error'];
}
if ($fac['estado'] === 'rectificada') {
    return ['ok' => false, 'msg' => 'La factura ' . $fac['numero'] . ' está rectificada: su estado es definitivo.', 'type' => 'error'];
}
if ($fac['estado'] === $estado) {
    return ['ok' => true, 'msg' => 'La factura ' . $fac['numero'] . ' ya estaba en ese estado.', 'type' => 'info'];
}

$hoy = date('Y-m-d');

try {
    $pdo->beginTransaction();

    if ($estado === 'pagada') {
        $pdo->prepare("UPDATE go_facturas SET estado='pagada', pagada_at=" . go_sql_now($pdo) . " WHERE id=?")->execute([$id]);

        if ($fac['direccion'] === 'recibida') {
            // ── Coste real de la obra (regla anti doble imputación) ──────────
            if (!empty($fac['obra_id'])) {
                $yaImputadoPorPedido = false;
                if (!empty($fac['pedido_id'])) {
                    // Si la recepción del pedido ya asentó el coste (origen 'pedido'),
                    // pagar su factura NO debe volver a imputarlo.
                    $st = $pdo->prepare("SELECT COUNT(*) FROM go_costes WHERE origen='pedido' AND origen_id=?");
                    $st->execute([(int)$fac['pedido_id']]);
                    $yaImputadoPorPedido = (int)$st->fetchColumn() > 0;
                }
                if (!$yaImputadoPorPedido) {
                    // go_coste_add es idempotente por (origen, origen_id): si esta
                    // factura ya imputó, actualiza en vez de duplicar.
                    $prov = go_fetch('go_proveedores', (int)$fac['proveedor_id']);
                    go_coste_add($pdo, (int)$fac['obra_id'], 'materiales', 'factura_prov', $id,
                        'Factura ' . $fac['numero'] . ($prov ? ' ' . $prov['nombre'] : ''),
                        (float)$fac['base'], $hoy);
                }
            }
            $tipoMov = 'pago';
            $concMov = 'Pago factura ' . $fac['numero'];
        } else {
            $tipoMov = 'cobro';
            $concMov = 'Cobro ' . $fac['numero'];
        }

        // ── Tesorería: actualizar el movimiento previsto de la factura o crearlo
        $st = $pdo->prepare('SELECT id FROM go_tesoreria WHERE factura_id = ? ORDER BY id LIMIT 1');
        $st->execute([$id]);
        $movId = (int)$st->fetchColumn();
        if ($movId) {
            $pdo->prepare("UPDATE go_tesoreria SET estado='realizado', fecha_real=?, importe=? WHERE id=?")
                ->execute([$hoy, (float)$fac['total'], $movId]);
        } else {
            $pdo->prepare("INSERT INTO go_tesoreria (tipo, concepto, importe, fecha_prevista, fecha_real, estado, obra_id, factura_id)
                           VALUES (?,?,?,?,?,'realizado',?,?)")
                ->execute([$tipoMov, $concMov, (float)$fac['total'], $fac['vencimiento'] ?: $hoy, $hoy,
                           $fac['obra_id'] ?: null, $id]);
        }
    } else {
        // emitida | vencida
        $pdo->prepare("UPDATE go_facturas SET estado=?, pagada_at=NULL WHERE id=?")->execute([$estado, $id]);

        if ($fac['estado'] === 'pagada') {
            // Revertir el rastro del pago: movimiento a previsto y coste de ESTA factura fuera
            $pdo->prepare("UPDATE go_tesoreria SET estado='previsto', fecha_real=NULL WHERE factura_id=? AND estado='realizado'")
                ->execute([$id]);
            $pdo->prepare("DELETE FROM go_costes WHERE origen='factura_prov' AND origen_id=?")->execute([$id]);
        }
    }

    $pdo->commit();
    go_audit('finanzas', 'go_facturas', $id, 'estado', 'estado', $fac['estado'], $estado);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Factura ' . $fac['numero'] . ' marcada como ' . go_estados_factura()[$estado]['label'] . '.', 'type' => 'success'];
