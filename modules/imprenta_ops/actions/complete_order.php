<?php
/** @var PDO $pdo */

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_ordenes.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

$orderId = max(0, (int) ($_POST['order_id'] ?? 0));
if ($orderId <= 0) {
    return ['ok' => false, 'error' => 'Orden de trabajo no válida.'];
}

global $pdo;

try {
    $stmt = $pdo->prepare('SELECT * FROM mod_print_work_orders WHERE id = ?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo cargar la orden.'];
}

if (!$order) {
    return ['ok' => false, 'error' => 'Orden no encontrada.'];
}

if ($order['status'] === 'completed') {
    return ['ok' => true, 'message' => 'La orden ya estaba completada.'];
}

try {
    $pdo->beginTransaction();

    // Actualizar estado de la orden
    $stmt = $pdo->prepare("UPDATE mod_print_work_orders SET status = 'completed', actual_end_at = NOW() WHERE id = ?");
    $stmt->execute([$orderId]);

    // Buscar los componentes del trabajo asociado
    $jobId = (int) $order['job_id'];
    $stmt = $pdo->prepare('SELECT * FROM mod_print_job_components WHERE job_id = ?');
    $stmt->execute([$jobId]);
    $components = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $machineUsage = [];

    $materialUsage = [];

    foreach ($components as $component) {
        if (empty($component['setup_json'])) continue;
        
        $setup = json_decode((string) $component['setup_json'], true);
        if (is_array($setup) && isset($setup['recommended'])) {
            $rec = $setup['recommended'];
            $mId = (int) ($rec['machine_id'] ?? 0);
            $sheets = (int) ($rec['total_sheets'] ?? 0);
            $materialId = (int) ($component['material_id'] ?? 0);
            
            if ($mId > 0 && $sheets > 0) {
                if (!isset($machineUsage[$mId])) {
                    $machineUsage[$mId] = 0;
                }
                $machineUsage[$mId] += $sheets;
            }

            if ($materialId > 0 && $sheets > 0) {
                if (!isset($materialUsage[$materialId])) {
                    $materialUsage[$materialId] = 0;
                }
                $materialUsage[$materialId] += $sheets;
            }
        }
    }

    // Actualizar contadores de las máquinas y de sus consumibles
    foreach ($machineUsage as $mId => $sheets) {
        $stmt = $pdo->prepare('UPDATE mod_print_machines SET total_counter = total_counter + ? WHERE id = ?');
        $stmt->execute([$sheets, $mId]);

        $stmt = $pdo->prepare('UPDATE mod_print_machine_consumables SET current_usage = current_usage + ? WHERE machine_id = ?');
        $stmt->execute([$sheets, $mId]);

        // Deducir uso de tinta
        $stmtInks = $pdo->prepare('SELECT ink_id, consumption_rate FROM mod_print_machine_inks WHERE machine_id = ?');
        $stmtInks->execute([$mId]);
        $inks = $stmtInks->fetchAll(PDO::FETCH_ASSOC);

        foreach ($inks as $ink) {
            $consumed = (float) $ink['consumption_rate'] * $sheets;
            if ($consumed > 0) {
                $stmtUpdateInk = $pdo->prepare('UPDATE mod_print_inks SET stock_qty = stock_qty - ? WHERE id = ?');
                $stmtUpdateInk->execute([$consumed, $ink['ink_id']]);
            }
        }
    }

    // Deducir materiales
    foreach ($materialUsage as $matId => $sheets) {
        $stmt = $pdo->prepare('UPDATE mod_print_materials SET stock_qty = stock_qty - ? WHERE id = ?');
        $stmt->execute([$sheets, $matId]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    return ['ok' => false, 'error' => 'No se pudo completar la orden y aplicar los contadores.'];
}

return ['ok' => true, 'message' => 'Orden completada. Se han deducido materiales y sumado desgaste a los consumibles.'];
