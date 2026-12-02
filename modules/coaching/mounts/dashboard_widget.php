<?php
/** @var PDO $pdo */
$count = 0;
$average = 0;
try {
    $count = (int) $pdo->query("SELECT COUNT(*) FROM coaching_engagements WHERE status = 'active'")->fetchColumn();
    $average = (int) round((float) $pdo->query("SELECT COALESCE(AVG(progress_percent), 0) FROM coaching_engagements WHERE status != 'closed'")->fetchColumn());
} catch (Throwable $e) {
    // Módulo no instalado o sin acceso: el widget no bloquea el dashboard.
}
?>
<a href="router.php?view=coaching_panel" hx-get="router.php?view=coaching_panel" hx-target="#main-content" data-ds-accent="special" class="block rounded-xl border border-secondary/10 bg-surface p-4 transition hover:border-[var(--ds-accent-border)]">
    <div class="flex items-start justify-between gap-3"><p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Coaching</p><i data-core-icon="sparkles" data-ds-accent-role="text" class="h-4 w-4"></i></div>
    <p class="mt-3 text-3xl font-display font-bold text-primary"><?php echo $count; ?></p>
    <p class="mt-1 text-xs text-secondary">acompañamientos activos · <?php echo $average; ?>% de progreso medio</p>
</a>
