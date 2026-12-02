<?php
/**
 * Reabrir una orden entregada (§9.2): grupos con permiso de edición de la orden (el permiso propio «gt_orden.reabrir» se retiró)
 * (permiso de la acción, lo valida el core), con motivo obligatorio y
 * trazabilidad en el historial de la orden y, si existe, en el del flujo.
 */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_orden.editar', 'gtot_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;
$orderId = (int) ($_POST['work_order_id'] ?? 0);
$motivo = mb_substr(trim((string) ($_POST['motivo'] ?? '')), 0, 500);
$estado = (string) ($_POST['status'] ?? 'listo_entrega');
$permitidos = ['recibido', 'diagnostico', 'esperando_aprobacion', 'esperando_piezas', 'reparando', 'control_calidad', 'listo_entrega'];
$userId = (int) ($GLOBALS['current_user_id'] ?? 0);

if ($orderId <= 0) {
    return ['ok' => false, 'error' => 'Orden inválida.'];
}
if ($motivo === '') {
    return ['ok' => false, 'error' => 'Indica el motivo de la reapertura.'];
}
if (!in_array($estado, $permitidos, true)) {
    $estado = 'listo_entrega';
}
try {
    $st = $pdo->prepare('SELECT status FROM mod_gt_work_orders WHERE id = ?');
    $st->execute([$orderId]);
    $actual = $st->fetchColumn();
    if ($actual === false) {
        return ['ok' => false, 'error' => 'No se encontró la orden.'];
    }
    if ((string) $actual !== 'entregado') {
        return ['ok' => false, 'error' => 'Solo se reabren órdenes entregadas.'];
    }
    $settings = gt_settings_get($pdo);
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE mod_gt_work_orders SET status = ?, closed_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?')->execute([$estado, $orderId, 'entregado']);
    $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'status', ?, ?, 0, ?)")
        ->execute([$orderId, 'Orden reabierta', 'Vuelve a «' . gt_status_label($settings, $estado) . '». Motivo: ' . $motivo, $userId ?: null]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('reopen_order gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo reabrir la orden.'];
}

// Flujo operativo (si existe): la fase se recoloca y queda la reapertura en su historial.
$gtotHook = __DIR__ . '/../lib/orden_flujo.php';
if (is_file($gtotHook)) {
    require_once $gtotHook;
    if (function_exists('gtot_tras_estado_externo')) {
        gtot_tras_estado_externo($pdo, $orderId, $userId);
        try {
            $f = gtot_en_uso($pdo, $orderId);
            if ($f !== null) {
                gtot_historial_add($pdo, $orderId, 'reapertura', null, (string) $f['fase'], 'Orden reabierta. Motivo: ' . $motivo, $userId);
            }
        } catch (Throwable $e) {
        }
    }
}
$aviso = '';
try {
    $fx = $pdo->prepare('SELECT factura_num FROM mod_gt_fact_ordenes WHERE work_order_id = ?');
    $fx->execute([$orderId]);
    $num = trim((string) ($fx->fetchColumn() ?: ''));
    if ($num !== '') {
        $aviso = ' Tenía la factura ' . $num . ': si cambian los importes, emite la rectificativa en Finanzas.';
    }
} catch (Throwable $e) {
}
return ['ok' => true, 'message' => 'Orden reabierta.' . $aviso];
