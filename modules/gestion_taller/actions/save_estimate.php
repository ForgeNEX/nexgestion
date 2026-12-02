<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_notify.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/commercial_budget.php';
$orderId = (int) ($_POST['work_order_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'draft'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$taxPercent = (float) ($_POST['tax_percent'] ?? 21);
$allowed = ['draft','sent','approved','rejected'];
if (!in_array($status, $allowed, true)) {
    $status = 'draft';
}
if ($orderId <= 0) {
    return ['ok' => false, 'error' => 'Orden inválida para presupuesto.'];
}

try {
    $previousStatus = '';
    try {
        $prevStmt = $pdo->prepare('SELECT status FROM mod_gt_estimates WHERE work_order_id = ? LIMIT 1');
        $prevStmt->execute([$orderId]);
        $previousStatus = trim((string) ($prevStmt->fetchColumn() ?: ''));
    } catch (Throwable $e) {
        $previousStatus = '';
    }

    // Cálculo común con el presupuesto CRM y la sección de orden de trabajo
    // (incluye servicios externos y descuentos si el taller usa esa sección).
    $totals = gt_presupuesto_totales($pdo, $orderId, $taxPercent);
    $totalParts = $totals['piezas'];
    $totalLabor = $totals['mano_obra'];
    $totalTax = $totals['iva'];
    $totalAmount = $totals['total'];
    gt_presupuesto_recordar_iva($pdo, $orderId, $taxPercent);

    // Se elige la sentencia por driver ANTES de preparar: con prepares nativos
    // MySQL rechaza la sintaxis ON CONFLICT de SQLite.
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $upsert = $pdo->prepare($driver === 'mysql'
        ? "INSERT INTO mod_gt_estimates (work_order_id, status, notes, total_parts, total_labor, total_tax, total_amount, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
        ON DUPLICATE KEY UPDATE status=VALUES(status), notes=VALUES(notes), total_parts=VALUES(total_parts), total_labor=VALUES(total_labor), total_tax=VALUES(total_tax), total_amount=VALUES(total_amount), updated_at=CURRENT_TIMESTAMP"
        : "INSERT INTO mod_gt_estimates (work_order_id, status, notes, total_parts, total_labor, total_tax, total_amount, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
    ON CONFLICT(work_order_id) DO UPDATE SET status=excluded.status, notes=excluded.notes, total_parts=excluded.total_parts, total_labor=excluded.total_labor, total_tax=excluded.total_tax, total_amount=excluded.total_amount, updated_at=CURRENT_TIMESTAMP");

    $upsert->execute([$orderId, $status, $notes !== '' ? $notes : null, $totalParts, $totalLabor, $totalTax, $totalAmount]);

    if ($status === 'sent' && $previousStatus !== 'sent') {
        gt_notify_for_order($pdo, $orderId, 'estimate_sent', ['amount' => number_format($totalAmount, 2, '.', '')]);
    }

    $budgetSync = gt_commercial_budget_sync($pdo, $orderId, (int) ($current_user_id ?? 0), (int) ($current_group_id ?? 0), $taxPercent);
    $budgetStatusSync = gt_commercial_budget_sync_status($pdo, $orderId, $status, (int) ($current_user_id ?? 0), (int) ($current_group_id ?? 0));
    return ['ok' => true, 'message' => 'Presupuesto CRM sincronizado: ' . number_format($totalAmount, 2) . ' EUR.' . gt_commercial_budget_feedback($budgetSync) . (($budgetStatusSync['ok'] ?? false) === false ? ' El estado CRM se actualizará al revisar el documento.' : '')];
} catch (Throwable $e) {
    error_log('save_estimate gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el presupuesto.'];
}
