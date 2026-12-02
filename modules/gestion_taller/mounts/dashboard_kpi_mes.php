<?php
require_once __DIR__ . '/../../../db.php';
$kpi = ['opened' => 0, 'delivered' => 0, 'pending_approval' => 0];
try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'mysql') {
        $kpi['opened'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE DATE_FORMAT(COALESCE(opened_at, created_at),'%Y-%m') = DATE_FORMAT(NOW(),'%Y-%m')")->fetchColumn();
        $kpi['delivered'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status='entregado' AND DATE_FORMAT(COALESCE(closed_at, updated_at),'%Y-%m') = DATE_FORMAT(NOW(),'%Y-%m')")->fetchColumn();
    } else {
        $kpi['opened'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE strftime('%Y-%m', COALESCE(opened_at, created_at)) = strftime('%Y-%m', 'now')")->fetchColumn();
        $kpi['delivered'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status='entregado' AND strftime('%Y-%m', COALESCE(closed_at, updated_at)) = strftime('%Y-%m', 'now')")->fetchColumn();
    }
    $kpi['pending_approval'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status='esperando_aprobacion'")->fetchColumn();
} catch (Throwable $e) {
}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Taller · Mes</h3>
        <button hx-get="router.php?view=gtot_flujo" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Abrir tablero</button>
    </div>
    <div class="grid grid-cols-3 gap-2 text-center">
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Ingresadas</p><p class="text-xl font-bold text-primary"><?php echo (int) $kpi['opened']; ?></p></div>
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Entregadas</p><p class="text-xl font-bold text-primary"><?php echo (int) $kpi['delivered']; ?></p></div>
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Pend. aprobación</p><p class="text-xl font-bold text-amber-600"><?php echo (int) $kpi['pending_approval']; ?></p></div>
    </div>
</section>
