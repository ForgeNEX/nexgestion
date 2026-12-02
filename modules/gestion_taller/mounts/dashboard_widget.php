<?php
require_once __DIR__ . '/../../../db.php';
$stats = ['active' => 0, 'ready' => 0, 'delivered_month' => 0];
try {
    $stats['active'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status <> 'entregado'")->fetchColumn();
    $stats['ready'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status = 'listo_entrega'")->fetchColumn();
    $monthPrefix = date('Y-m') . '%';
    $deliveredStmt = $pdo->prepare("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status='entregado' AND COALESCE(closed_at, updated_at) LIKE ?");
    $deliveredStmt->execute([$monthPrefix]);
    $stats['delivered_month'] = (int) $deliveredStmt->fetchColumn();
} catch (Throwable $e) {}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-4"><div class="flex items-center justify-between mb-3"><h3 class="font-display font-bold text-primary uppercase tracking-tight">Taller · Estado</h3><button hx-get="router.php?view=gtot_flujo" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Abrir tablero</button></div><div class="grid grid-cols-3 gap-2 text-center"><div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Activas</p><p class="text-xl font-bold text-primary"><?php echo (int)$stats['active']; ?></p></div><div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Listas</p><p class="text-xl font-bold text-emerald-600"><?php echo (int)$stats['ready']; ?></p></div><div class="rounded border border-secondary/10 bg-neutral/20 p-2"><p class="label-mono text-[8px] text-secondary">Entregadas</p><p class="text-xl font-bold text-primary"><?php echo (int)$stats['delivered_month']; ?></p></div></div></section>
