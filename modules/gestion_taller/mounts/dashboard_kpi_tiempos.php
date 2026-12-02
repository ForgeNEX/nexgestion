<?php
require_once __DIR__ . '/../../../db.php';
$kpi = ['avg_days_month' => 0.0, 'max_days_month' => 0.0, 'repairing_now' => 0];
try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'mysql') {
        $avgStmt = $pdo->query("SELECT COALESCE(AVG(TIMESTAMPDIFF(HOUR, opened_at, COALESCE(closed_at,updated_at))/24),0) FROM mod_gt_work_orders WHERE status='entregado' AND DATE_FORMAT(COALESCE(closed_at,updated_at),'%Y-%m') = DATE_FORMAT(NOW(),'%Y-%m')");
        $maxStmt = $pdo->query("SELECT COALESCE(MAX(TIMESTAMPDIFF(HOUR, opened_at, COALESCE(closed_at,updated_at))/24),0) FROM mod_gt_work_orders WHERE status='entregado' AND DATE_FORMAT(COALESCE(closed_at,updated_at),'%Y-%m') = DATE_FORMAT(NOW(),'%Y-%m')");
    } else {
        $avgStmt = $pdo->query("SELECT COALESCE(AVG((julianday(COALESCE(closed_at,updated_at)) - julianday(opened_at))),0) FROM mod_gt_work_orders WHERE status='entregado' AND strftime('%Y-%m', COALESCE(closed_at,updated_at)) = strftime('%Y-%m', 'now')");
        $maxStmt = $pdo->query("SELECT COALESCE(MAX((julianday(COALESCE(closed_at,updated_at)) - julianday(opened_at))),0) FROM mod_gt_work_orders WHERE status='entregado' AND strftime('%Y-%m', COALESCE(closed_at,updated_at)) = strftime('%Y-%m', 'now')");
    }
    $kpi['avg_days_month'] = (float) ($avgStmt ? $avgStmt->fetchColumn() : 0);
    $kpi['max_days_month'] = (float) ($maxStmt ? $maxStmt->fetchColumn() : 0);
    $kpi['repairing_now'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status='reparando'")->fetchColumn();
} catch (Throwable $e) {
}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Taller · Tiempos</h3>
        <button hx-get="router.php?view=gtot_flujo" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Flujo</button>
    </div>
    <div class="grid grid-cols-3 gap-2 text-center">
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Media días</p><p class="text-xl font-bold text-primary"><?php echo number_format($kpi['avg_days_month'], 1); ?></p></div>
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Máx días</p><p class="text-xl font-bold text-primary"><?php echo number_format($kpi['max_days_month'], 1); ?></p></div>
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Reparando</p><p class="text-xl font-bold text-tertiary"><?php echo (int) $kpi['repairing_now']; ?></p></div>
    </div>
</section>
