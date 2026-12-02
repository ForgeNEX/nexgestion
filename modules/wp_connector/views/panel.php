<?php
/** @var PDO $pdo */

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$sites = [];
$runs = [];
try {
    $stmtSites = $pdo->query('SELECT id, site_key, site_name, base_url, mode, is_active, last_pull_at, updated_at FROM wp_connector_sites ORDER BY id DESC');
    $sites = $stmtSites ? $stmtSites->fetchAll(PDO::FETCH_ASSOC) : [];
    $stmtRuns = $pdo->query('SELECT id, site_id, run_type, status, entity, created_at, finished_at, error_message, stats_json FROM wp_connector_sync_runs ORDER BY id DESC LIMIT 20');
    $runs = $stmtRuns ? $stmtRuns->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $sites = [];
    $runs = [];
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'WP Connector';
    $moduleHeroDescription = 'Gestión operativa de WP Connector.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <div class="flex items-center justify-between gap-3">
        <button hx-get="router.php?view=wp_connector_admin" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Abrir Admin</button>
    </div>

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string) ($flash['message'] ?? 'Operación completada.')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string) ($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase">Sitios conectados</h3>
        <?php if (empty($sites)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin sitios configurados todavía.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($sites as $site): ?>
                    <article class="rounded-md border border-secondary/15 bg-neutral/30 px-3 py-3 flex items-center justify-between gap-3">
                        <div>
                            <p class="font-semibold text-primary"><?php echo s((string) ($site['site_name'] ?? 'Sitio')); ?> <span class="label-mono text-[9px] text-secondary">(<?php echo s((string) ($site['site_key'] ?? '')); ?>)</span></p>
                            <p class="label-mono text-[10px] text-secondary"><?php echo s((string) ($site['base_url'] ?? '')); ?> · modo: <?php echo s((string) ($site['mode'] ?? 'pull')); ?><?php if (!empty($site['last_pull_at'])): ?> · último pull: <?php echo s((string) $site['last_pull_at']); ?><?php endif; ?></p>
                        </div>
                        <span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo ((int) ($site['is_active'] ?? 0) === 1) ? 'bg-emerald-500/10 text-emerald-700' : 'bg-red-500/10 text-red-700'; ?>"><?php echo ((int) ($site['is_active'] ?? 0) === 1) ? 'activo' : 'inactivo'; ?></span>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase">Últimas ejecuciones</h3>
        <?php if (empty($runs)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin ejecuciones registradas.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($runs as $run): ?>
                    <?php $stats = json_decode((string) ($run['stats_json'] ?? ''), true); ?>
                    <article class="rounded-md border border-secondary/15 bg-neutral/30 px-3 py-2">
                        <p class="label-mono text-[10px] text-primary">#<?php echo (int) ($run['id'] ?? 0); ?> · site_id=<?php echo (int) ($run['site_id'] ?? 0); ?> · <?php echo s((string) ($run['run_type'] ?? 'pull')); ?> · <?php echo s((string) ($run['status'] ?? 'queued')); ?></p>
                        <?php if (is_array($stats)): ?>
                            <p class="label-mono text-[10px] text-secondary">Clientes: <?php echo (int) ($stats['customers_processed'] ?? 0); ?> · Pedidos: <?php echo (int) ($stats['orders_processed'] ?? 0); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($run['error_message'])): ?>
                            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $run['error_message']); ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
