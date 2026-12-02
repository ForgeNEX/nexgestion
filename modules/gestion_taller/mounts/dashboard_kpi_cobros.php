<?php
require_once __DIR__ . '/../../../db.php';
$kpi = ['facturado_mes' => 0.0, 'ticket_medio' => 0.0, 'pendiente_presupuesto' => 0.0, 'cobrado_mes' => 0.0, 'pendiente_cobro' => 0.0];
try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'mysql') {
        $stmt1 = $pdo->query("SELECT COALESCE(SUM(e.total_amount),0) FROM mod_gt_estimates e INNER JOIN mod_gt_work_orders o ON o.id=e.work_order_id WHERE o.status='entregado' AND DATE_FORMAT(COALESCE(o.closed_at,o.updated_at),'%Y-%m') = DATE_FORMAT(NOW(),'%Y-%m')");
        $stmt2 = $pdo->query("SELECT COALESCE(AVG(e.total_amount),0) FROM mod_gt_estimates e INNER JOIN mod_gt_work_orders o ON o.id=e.work_order_id WHERE o.status='entregado' AND DATE_FORMAT(COALESCE(o.closed_at,o.updated_at),'%Y-%m') = DATE_FORMAT(NOW(),'%Y-%m')");
    } else {
        $stmt1 = $pdo->query("SELECT COALESCE(SUM(e.total_amount),0) FROM mod_gt_estimates e INNER JOIN mod_gt_work_orders o ON o.id=e.work_order_id WHERE o.status='entregado' AND strftime('%Y-%m', COALESCE(o.closed_at,o.updated_at)) = strftime('%Y-%m', 'now')");
        $stmt2 = $pdo->query("SELECT COALESCE(AVG(e.total_amount),0) FROM mod_gt_estimates e INNER JOIN mod_gt_work_orders o ON o.id=e.work_order_id WHERE o.status='entregado' AND strftime('%Y-%m', COALESCE(o.closed_at,o.updated_at)) = strftime('%Y-%m', 'now')");
    }
    $kpi['facturado_mes'] = (float) ($stmt1 ? $stmt1->fetchColumn() : 0);
    $kpi['ticket_medio'] = (float) ($stmt2 ? $stmt2->fetchColumn() : 0);
    $pendStmt = $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM mod_gt_estimates WHERE status IN ('draft','sent')");
    $kpi['pendiente_presupuesto'] = (float) ($pendStmt ? $pendStmt->fetchColumn() : 0);
} catch (Throwable $e) {
}
// Cobro real (1.7.0): lo cobrado este mes según los cobros registrados y lo que falta por
// cobrar de las órdenes listas o entregadas (payment_* es el resumen de esos cobros).
try {
    $mesIni = date('Y-m-01 00:00:00');
    $c = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN tipo = 'devolucion' THEN -importe ELSE importe END), 0) FROM mod_gt_cobros WHERE fecha >= ?");
    $c->execute([$mesIni]);
    $kpi['cobrado_mes'] = (float) $c->fetchColumn();
    $pc = $pdo->query("SELECT COALESCE(SUM(CASE WHEN e.total_amount > COALESCE(o.paid_amount, 0) THEN e.total_amount - COALESCE(o.paid_amount, 0) ELSE 0 END), 0)
        FROM mod_gt_work_orders o INNER JOIN mod_gt_estimates e ON e.work_order_id = o.id
        WHERE o.status IN ('listo_entrega', 'entregado') AND COALESCE(o.payment_status, 'pending') NOT IN ('paid', 'waived')");
    $kpi['pendiente_cobro'] = (float) ($pc ? $pc->fetchColumn() : 0);
} catch (Throwable $e) {
}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Taller · Cobros</h3>
        <button hx-get="router.php?view=gt_historial" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Ver historial</button>
    </div>
    <div class="grid grid-cols-1 gap-2">
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2 flex items-center justify-between"><p class="label-mono text-[8px] text-secondary">Facturado mes</p><p class="text-lg font-bold text-primary"><?php echo number_format($kpi['facturado_mes'], 2); ?> EUR</p></div>
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2 flex items-center justify-between"><p class="label-mono text-[8px] text-secondary">Ticket medio mes</p><p class="text-lg font-bold text-primary"><?php echo number_format($kpi['ticket_medio'], 2); ?> EUR</p></div>
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2 flex items-center justify-between"><p class="label-mono text-[8px] text-secondary">Cobrado este mes</p><p class="text-lg font-bold text-emerald-700"><?php echo number_format($kpi['cobrado_mes'], 2); ?> EUR</p></div>
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2 flex items-center justify-between"><p class="label-mono text-[8px] text-secondary">Pendiente de cobro</p><p class="text-lg font-bold text-amber-600"><?php echo number_format($kpi['pendiente_cobro'], 2); ?> EUR</p></div>
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2 flex items-center justify-between"><p class="label-mono text-[8px] text-secondary">Pendiente presupuestos</p><p class="text-lg font-bold text-amber-600"><?php echo number_format($kpi['pendiente_presupuesto'], 2); ?> EUR</p></div>
    </div>
</section>
