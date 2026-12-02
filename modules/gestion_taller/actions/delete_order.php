<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

$orderId = (int) ($_POST['work_order_id'] ?? 0);
if ($orderId <= 0) {
    return ['ok' => false, 'error' => 'Orden inválida.'];
}

try {
    $stmt = $pdo->prepare('SELECT id, status FROM mod_gt_work_orders WHERE id = ? LIMIT 1');
    $stmt->execute([$orderId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!is_array($row)) {
        return ['ok' => false, 'error' => 'No se encontró la orden.'];
    }
    if ((string) ($row['status'] ?? '') !== 'entregado') {
        return ['ok' => false, 'error' => 'Solo se pueden borrar órdenes entregadas.'];
    }
    // Con factura o con cobros la orden es un documento contable: no se borra.
    foreach ([
        ["SELECT COUNT(*) FROM mod_gt_ot_ordenes WHERE work_order_id = ? AND COALESCE(cierre_factura_num, '') <> ''", 'tiene factura registrada'],
        ['SELECT COUNT(*) FROM mod_gt_cobros WHERE work_order_id = ?', 'tiene cobros registrados'],
    ] as [$gtSqlBloqueo, $gtMotivo]) {
        try {
            $gtSt = $pdo->prepare($gtSqlBloqueo);
            $gtSt->execute([$orderId]);
            if ((int) $gtSt->fetchColumn() > 0) {
                return ['ok' => false, 'error' => 'No se puede eliminar: la orden ' . $gtMotivo . '. Queda en el historial.'];
            }
        } catch (Throwable $e) {
            // tabla de esa sección no instalada
        }
    }

    // Datos y ficheros de «Orden de trabajo y flujo operativo», si la sección existe.
    $gtotHook = __DIR__ . '/../lib/orden_flujo.php';
    if (is_file($gtotHook)) {
        require_once $gtotHook;
    }
    if (function_exists('gtot_limpiar_orden')) {
        gtot_limpiar_orden($pdo, $orderId);
    }

    $del = $pdo->prepare('DELETE FROM mod_gt_work_orders WHERE id = ?');
    $del->execute([$orderId]);
    if ((int) $del->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se pudo borrar la orden.'];
    }

    return ['ok' => true, 'message' => 'Orden entregada eliminada correctamente.'];
} catch (Throwable $e) {
    error_log('delete_order gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo borrar la orden.'];
}
