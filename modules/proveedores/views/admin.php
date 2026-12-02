<?php
/** @var PDO $pdo */
$totalProv = $totalProd = $totalPed = $volumen = 0;
$recentLogs = [];
try {
    $st = $pdo->query('SELECT COUNT(*) FROM prov_proveedores');               $totalProv = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(*) FROM prov_productos');                  $totalProd = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(*) FROM prov_pedidos');                    $totalPed  = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COALESCE(SUM(total),0) FROM prov_pedidos WHERE estado NOT IN ('cancelado','borrador')"); $volumen = (float)$st->fetchColumn();
} catch (Throwable $e) {}

// Últimas notas y evaluaciones como "actividad reciente"
try {
    $st = $pdo->query('SELECT pr.nombre prov_nombre, n.nota texto, n.created_at FROM prov_notas n JOIN prov_proveedores pr ON pr.id=n.proveedor_id ORDER BY n.created_at DESC LIMIT 10');
    $recentLogs = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>
<div data-module-root="proveedores" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="label-mono text-secondary mb-1">Módulo · Proveedores</p>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary">Admin</h2>
        </div>
        <a hx-get="router.php?view=proveedores_panel" hx-target="#main-content" class="px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer inline-flex items-center gap-1" hx-push-url="true"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Panel</a>
    </div>

    <!-- Estadísticas globales -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary inline-flex items-center gap-1"><i data-lucide="building-2" class="w-3.5 h-3.5"></i> Total proveedores</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $totalProv; ?></p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary inline-flex items-center gap-1"><i data-lucide="package" class="w-3.5 h-3.5"></i> Productos catalogados</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $totalProd; ?></p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary inline-flex items-center gap-1"><i data-lucide="shopping-cart" class="w-3.5 h-3.5"></i> Pedidos registrados</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $totalPed; ?></p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary inline-flex items-center gap-1"><i data-lucide="bar-chart-3" class="w-3.5 h-3.5"></i> Volumen histórico</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo number_format($volumen,0,',','.'); ?> €</p>
        </div>
    </div>

    <!-- Actividad reciente -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase">Últimas actividades (notas)</h3>
        <?php if (empty($recentLogs)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin actividad reciente.</p>
        <?php else: ?>
            <ul class="space-y-1.5">
                <?php foreach ($recentLogs as $log): ?>
                <li class="flex gap-3 items-start rounded-md bg-neutral/20 border border-secondary/10 px-3 py-2">
                    <span class="label-mono text-[9px] text-secondary whitespace-nowrap"><?php echo s(substr((string)$log['created_at'],0,16)); ?></span>
                    <span class="label-mono text-[9px] text-tertiary whitespace-nowrap"><?php echo s((string)$log['prov_nombre']); ?></span>
                    <span class="text-xs text-secondary flex-1"><?php echo s(mb_substr((string)$log['texto'],0,100)); ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <!-- Accesos rápidos -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase">Acciones del módulo</h3>
        <div class="flex flex-wrap gap-2">
            <a hx-get="router.php?view=proveedores_ajustes" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer inline-flex items-center gap-1" hx-push-url="true"><i data-lucide="sliders-horizontal" class="w-3.5 h-3.5"></i> Ir a Ajustes</a>
            <a hx-get="router.php?view=proveedores_analisis" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer inline-flex items-center gap-1" hx-push-url="true"><i data-lucide="bar-chart-3" class="w-3.5 h-3.5"></i> Ver Análisis</a>
            <a href="router.php?view=proveedores_panel&action=ping" target="_blank" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary inline-flex items-center gap-1"><i data-lucide="radio" class="w-3.5 h-3.5"></i> Ping</a>
        </div>
        <p class="label-mono text-[9px] text-secondary mt-2">
            Módulo: <strong>proveedores</strong> · Versión 2.2.0 · Tablas: <code>prov_*</code>
        </p>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/ui_enter_tab.php'; prov_enter_tab_js(); ?>
