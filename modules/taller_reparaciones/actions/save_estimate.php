<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_orden.editar'], ['POST']);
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
        $prevStmt = $pdo->prepare('SELECT status FROM mod_tr_estimates WHERE work_order_id = ? LIMIT 1');
        $prevStmt->execute([$orderId]);
        $previousStatus = trim((string) ($prevStmt->fetchColumn() ?: ''));
    } catch (Throwable $e) {
        $previousStatus = '';
    }

    $partsStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity * unit_price),0) FROM mod_tr_parts_used WHERE work_order_id = ?');
    $partsStmt->execute([$orderId]);
    $totalParts = (float) $partsStmt->fetchColumn();

    $laborStmt = $pdo->prepare('SELECT COALESCE(SUM((minutes / 60.0) * hourly_rate),0) FROM mod_tr_labor_entries WHERE work_order_id = ?');
    $laborStmt->execute([$orderId]);
    $totalLabor = (float) $laborStmt->fetchColumn();

    $baseTotal = $totalParts + $totalLabor;
    $totalTax = round($baseTotal * max(0, $taxPercent) / 100, 2);
    $totalAmount = round($baseTotal + $totalTax, 2);

    $upsert = $pdo->prepare("INSERT INTO mod_tr_estimates (work_order_id, status, notes, total_parts, total_labor, total_tax, total_amount, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
    ON CONFLICT(work_order_id) DO UPDATE SET status=excluded.status, notes=excluded.notes, total_parts=excluded.total_parts, total_labor=excluded.total_labor, total_tax=excluded.total_tax, total_amount=excluded.total_amount, updated_at=CURRENT_TIMESTAMP");

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql') {
        $upsert = $pdo->prepare("INSERT INTO mod_tr_estimates (work_order_id, status, notes, total_parts, total_labor, total_tax, total_amount, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
        ON DUPLICATE KEY UPDATE status=VALUES(status), notes=VALUES(notes), total_parts=VALUES(total_parts), total_labor=VALUES(total_labor), total_tax=VALUES(total_tax), total_amount=VALUES(total_amount), updated_at=CURRENT_TIMESTAMP");
    }

    $upsert->execute([$orderId, $status, $notes !== '' ? $notes : null, $totalParts, $totalLabor, $totalTax, $totalAmount]);

    if ($status === 'sent' && $previousStatus !== 'sent') {
        tr_notify_for_order($pdo, $orderId, 'estimate_sent', ['amount' => number_format($totalAmount, 2, '.', '')]);
    }

    $budgetSync = tr_commercial_budget_sync($pdo, $orderId, (int) ($current_user_id ?? 0), (int) ($current_group_id ?? 0), $taxPercent);
    $budgetStatusSync = tr_commercial_budget_sync_status($pdo, $orderId, $status, (int) ($current_user_id ?? 0), (int) ($current_group_id ?? 0));
    return ['ok' => true, 'message' => 'Presupuesto CRM sincronizado: ' . number_format($totalAmount, 2) . ' EUR.' . tr_commercial_budget_feedback($budgetSync) . (($budgetStatusSync['ok'] ?? false) === false ? ' El estado CRM se actualizará al revisar el documento.' : '')];
} catch (Throwable $e) {
    error_log('save_estimate taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el presupuesto.'];
}
