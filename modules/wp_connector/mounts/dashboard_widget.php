<?php
/** @var PDO $pdo */
$sites = 0;
$runsOk = 0;
try {
    $sites = (int) ($pdo->query('SELECT COUNT(*) FROM wp_connector_sites WHERE is_active = 1')->fetchColumn() ?: 0);
    $runsOk = (int) ($pdo->query("SELECT COUNT(*) FROM wp_connector_sync_runs WHERE status = 'success'")->fetchColumn() ?: 0);
} catch (Throwable $e) {
    $sites = 0;
    $runsOk = 0;
}
?>
<div class="bg-surface border border-secondary/10 rounded-lg p-4 space-y-2">
    <p class="label-mono text-[10px] text-secondary">WP Sync</p>
    <p class="text-3xl font-display font-bold text-primary"><?php echo $sites; ?></p>
    <p class="label-mono text-[10px] text-secondary">Sitios activos · sync ok: <?php echo $runsOk; ?></p>
    <button hx-get="router.php?view=wp_connector_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary border border-tertiary/30 px-2 py-1 rounded-xs hover:bg-tertiary/10">Abrir conector</button>
</div>
