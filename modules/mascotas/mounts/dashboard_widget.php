<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_dashboard_metrics.php';
$metrics = clientes_peludos_dashboard_metrics($pdo);
?>
<a href="router.php?view=clientes_peludos_panel" hx-get="router.php?view=clientes_peludos_panel" hx-target="#main-content" data-module-root="clientes_peludos_dashboard_overview" class="block rounded-md border border-secondary/15 bg-surface px-4 py-3 transition hover:border-tertiary/30 hover:bg-neutral/20">
    <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Clientes Peludos</p>
    <p class="text-3xl font-display font-bold text-primary"><?php echo (int) ($metrics['total_pets'] ?? 0); ?></p>
    <p class="label-mono text-[10px] text-secondary">Expedientes totales</p>
    <p class="text-xs text-secondary">Activos: <strong class="text-primary"><?php echo (int) ($metrics['active_pets'] ?? 0); ?></strong></p>
    <p class="text-xs text-secondary">Alertas médicas: <strong class="text-primary"><?php echo (int) ($metrics['medical_alerts'] ?? 0); ?></strong></p>
</a>
