<?php
require_once __DIR__ . '/../../../db.php';
$kpi = ['opened' => 0, 'delivered' => 0, 'active' => 0];
try {
    // Fecha de corte calculada en PHP: DATE('now','-6 day') solo existe en SQLite y en MySQL rompía el widget.
    $desde = date('Y-m-d 00:00:00', strtotime('-6 days'));
    $st = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_work_orders WHERE COALESCE(opened_at, created_at) >= ?');
    $st->execute([$desde]);
    $kpi['opened'] = (int) $st->fetchColumn();
    $st = $pdo->prepare("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status = 'entregado' AND COALESCE(closed_at, updated_at) >= ?");
    $st->execute([$desde]);
    $kpi['delivered'] = (int) $st->fetchColumn();
    $kpi['active'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status <> 'entregado'")->fetchColumn();
} catch (Throwable $e) {
}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Taller · Semana</h3>
        <button hx-get="router.php?view=gt_activos" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Ver activas</button>
    </div>
    <div class="grid grid-cols-3 gap-2 text-center">
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Ingresos</p><p class="text-xl font-bold text-primary"><?php echo (int) $kpi['opened']; ?></p></div>
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Entregas</p><p class="text-xl font-bold text-emerald-600"><?php echo (int) $kpi['delivered']; ?></p></div>
        <div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Activas</p><p class="text-xl font-bold text-primary"><?php echo (int) $kpi['active']; ?></p></div>
    </div>
</section>
