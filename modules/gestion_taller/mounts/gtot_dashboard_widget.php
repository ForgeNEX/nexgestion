<?php
/** Widget del dashboard: órdenes activas por fase del flujo y órdenes en pausa. */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/orden_flujo.php';

$gtotWFases = [];
$gtotWCuentas = [];
$gtotWPausadas = 0;
try {
    $gtotWFases = gtot_fases($pdo);
    $rows = $pdo->query("SELECT f.fase, f.pausada FROM mod_gt_ot_ordenes f INNER JOIN mod_gt_work_orders o ON o.id = f.work_order_id WHERE o.status <> 'entregado'")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $r) {
        $gtotWCuentas[(string) $r['fase']] = ($gtotWCuentas[(string) $r['fase']] ?? 0) + 1;
        $gtotWPausadas += (int) $r['pausada'] === 1 ? 1 : 0;
    }
} catch (Throwable $e) {
}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Taller · Flujo</h3>
        <button type="button" hx-get="router.php?view=gtot_flujo" hx-target="#main-content" hx-push-url="admin.php?view=gtot_flujo" class="label-mono text-[9px] text-tertiary">Abrir flujo</button>
    </div>
    <ul class="space-y-1">
        <?php foreach ($gtotWFases as $slug => $f): if (!empty($f['final'])) { continue; } ?>
            <li class="flex items-center justify-between text-xs"><span class="text-secondary"><?php echo s((string) $f['label']); ?></span><span class="font-bold text-primary"><?php echo (int) ($gtotWCuentas[$slug] ?? 0); ?></span></li>
        <?php endforeach; ?>
        <li class="flex items-center justify-between text-xs border-t border-secondary/10 pt-1"><span class="text-amber-700">En pausa</span><span class="font-bold text-primary"><?php echo (int) $gtotWPausadas; ?></span></li>
    </ul>
</section>
