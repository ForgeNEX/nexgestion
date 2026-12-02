<?php
/** @var PDO $pdo */

$stats = [];
try {
    $stats['jobs_count'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_print_jobs")->fetchColumn();
    $stats['orders_count'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_print_work_orders WHERE status IN ('planned', 'in_production')")->fetchColumn();
    $stats['machines_count'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_print_machines WHERE status = 'active'")->fetchColumn();
    
    $stats['recent_jobs'] = $pdo->query("SELECT id, title, status FROM mod_print_jobs ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $stats['active_orders'] = $pdo->query("SELECT o.id, o.order_number, j.title, o.status FROM mod_print_work_orders o JOIN mod_print_jobs j ON o.job_id = j.id WHERE o.status != 'completed' ORDER BY o.id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
}

$widgetCatalog = [
    'kpi_trabajos' => ['label' => 'Presupuestos', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_ordenes' => ['label' => 'Órdenes Activas', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_maquinas' => ['label' => 'Equipos', 'kind' => 'kpi', 'span' => 'small'],
    'list_recent_jobs' => ['label' => 'Presupuestos Recientes', 'kind' => 'list', 'span' => 'wide'],
    'list_active_orders' => ['label' => 'Producción en Marcha', 'kind' => 'list', 'span' => 'wide'],
    'quick_actions' => ['label' => 'Acciones Rápidas', 'kind' => 'actions', 'span' => 'wide'],
];

$widgetLabels = [];
foreach ($widgetCatalog as $id => $meta) {
    $widgetLabels[$id] = (string) ($meta['label'] ?? $id);
}

$layoutContainerId = 'dashboard-layout';
$imprentaGridDefaults = [
    'kpi_trabajos' => ['w' => 4, 'h' => 2, 'minW' => 2, 'minH' => 2, 'maxW' => 6, 'maxH' => 4, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'kpi_ordenes' => ['w' => 4, 'h' => 2, 'minW' => 2, 'minH' => 2, 'maxW' => 6, 'maxH' => 4, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'kpi_maquinas' => ['w' => 4, 'h' => 2, 'minW' => 2, 'minH' => 2, 'maxW' => 6, 'maxH' => 4, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'list_recent_jobs' => ['w' => 6, 'h' => 5, 'minW' => 3, 'minH' => 4, 'maxW' => 12, 'maxH' => 16, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'list_active_orders' => ['w' => 6, 'h' => 5, 'minW' => 3, 'minH' => 4, 'maxW' => 12, 'maxH' => 16, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'quick_actions' => ['w' => 12, 'h' => 3, 'minW' => 4, 'minH' => 3, 'maxW' => 12, 'maxH' => 8, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
];

if (!function_exists('dashboard_tooltip_trigger')) {
    function dashboard_tooltip_trigger(string $message, string $placement = 'top'): string {
        $safeMessage = s($message);
        $safePlacement = s($placement);
        return '<span class="core-pines-tooltip-trigger" data-core-pines-tooltip="1" data-tooltip-content="' . $safeMessage . '" data-tooltip-placement="' . $safePlacement . '" aria-label="' . $safeMessage . '" tabindex="0" role="button"><span class="core-pines-tooltip-trigger__icon">?</span></span>';
    }
}
$dashboardTooltipMap = [
    'kpi_trabajos' => 'Total de presupuestos en proceso o finalizados.',
    'kpi_ordenes' => 'Órdenes de trabajo que están actualmente en el taller.',
    'kpi_maquinas' => 'Equipos disponibles para asignar a producción.',
    'list_recent_jobs' => 'Los últimos 5 presupuestos creados.',
    'list_active_orders' => 'Las órdenes que están siendo procesadas en taller.',
    'quick_actions' => 'Atajos a las tareas más comunes.',
];
?>
<div data-module-root="imprenta_ops" data-ds-dashboard="1" class="space-y-6 animate-in fade-in slide-in-from-bottom-2 duration-500 min-w-0">
    <?php ob_start(); ?>
        <?php include __DIR__ . '/../../../views/partials/core_dashboard_grid_editor.php'; ?>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'imprenta_ops_dashboard';
        $moduleHeroTitle = 'Producción';
        $moduleHeroDescription = 'Centro de mando para cotizaciones y taller de impresión.';
        include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <div id="dashboard-layout" class="min-w-0" style="opacity:0;pointer-events:none;">
        <?php foreach (array_keys($widgetCatalog) as $widgetId): ?>
            <?php
            $meta = $widgetCatalog[$widgetId] ?? null;
            if (!$meta) continue;
            $span = (($meta['span'] ?? 'small') === 'wide') ? 2 : 1;
            $kind = (string) ($meta['kind'] ?? '');
            $isKpiWidget = $kind === 'kpi';
            
            // Piloto "color donde importa mirar" (2026-09, propagacion del
            // Dashboard global): el mapa anterior repartia un color por widget
            // -Presupuestos azul, Ordenes ambar, Equipos verde- sin que eso
            // dijera nada del dato. Con los tres KPI coloreados, ninguno
            // señalaba. Ninguno tiene comparacion ni umbral calculado por el
            // dominio, asi que ninguno inventa direccion: los tres quedan
            // neutros.
            //
            // Y `data-ds-tone` deja de emitirse por completo (CRMUI-054): esa
            // regla rellena la superficie entera con !important, y para los
            // paneles emitia 'default', un tono que Theme V2 no mapea. Eso
            // dejaba `--ds-tone-surface` sin valor, invalidaba la declaracion
            // y los paneles se quedaban SIN FONDO pese a su clase `bg-surface`.
            // El tono viaja ahora solo como `data-ds-accent`, que pinta la
            // barra lateral de 3px y nunca el relleno.
            $widgetTone = $isKpiWidget ? 'neutral' : '';
            $articleClass = $isKpiWidget
                ? 'bg-white border border-secondary/10 rounded-2xl p-5 shadow-xs hover:shadow-md transition-all'
                : 'bg-surface border border-secondary/10 rounded-xl p-4';
            ?>
            <article
                data-layout-item="<?php echo s($widgetId); ?>"
                data-layout-span-desktop="<?php echo (int) $span; ?>"
                data-layout-span-tablet="<?php echo (int) $span; ?>"
                data-ds-widget-kind="<?php echo s($kind !== '' ? $kind : 'module'); ?>"
                <?php echo $widgetTone !== '' ? 'data-ds-accent="' . s($widgetTone) . '"' : ''; ?>
                <?php echo $isKpiWidget ? 'data-motion-reveal="1"' : ''; ?>
                class="<?php echo s($articleClass); ?> min-w-0"
            >
                <?php if ($widgetId === 'kpi_trabajos'): ?>
                    <button type="button" hx-get="router.php?view=imprenta_ops_trabajos" hx-target="#main-content" hx-swap="innerHTML show:window:top" class="block w-full text-left hover:opacity-90 transition-opacity">
                        <div class="flex items-center justify-between mb-2"><p class="label-mono text-[10px] text-secondary flex items-center">Presupuestos <?php echo dashboard_tooltip_trigger($dashboardTooltipMap['kpi_trabajos']); ?></p><span class="px-2 py-1 rounded-full text-[10px] font-semibold bg-blue-100 text-blue-700">Comercial</span></div>
                        <p class="text-4xl font-display font-bold text-primary"><?php echo (int) ($stats['jobs_count'] ?? 0); ?></p>
                    </button>
                <?php elseif ($widgetId === 'kpi_ordenes'): ?>
                    <button type="button" hx-get="router.php?view=imprenta_ops_ordenes" hx-target="#main-content" hx-swap="innerHTML show:window:top" class="block w-full text-left hover:opacity-90 transition-opacity">
                        <div class="flex items-center justify-between mb-2"><p class="label-mono text-[10px] text-secondary flex items-center">Órdenes Activas <?php echo dashboard_tooltip_trigger($dashboardTooltipMap['kpi_ordenes']); ?></p><span class="px-2 py-1 rounded-full text-[10px] font-semibold bg-amber-100 text-amber-700">Taller</span></div>
                        <p class="text-4xl font-display font-bold text-amber-700"><?php echo (int) ($stats['orders_count'] ?? 0); ?></p>
                    </button>
                <?php elseif ($widgetId === 'kpi_maquinas'): ?>
                    <button type="button" hx-get="router.php?view=imprenta_ops_maquinas" hx-target="#main-content" hx-swap="innerHTML show:window:top" class="block w-full text-left hover:opacity-90 transition-opacity">
                        <div class="flex items-center justify-between mb-2"><p class="label-mono text-[10px] text-secondary flex items-center">Equipos <?php echo dashboard_tooltip_trigger($dashboardTooltipMap['kpi_maquinas']); ?></p><span class="px-2 py-1 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-700">Recursos</span></div>
                        <p class="text-4xl font-display font-bold text-emerald-700"><?php echo (int) ($stats['machines_count'] ?? 0); ?></p>
                    </button>
                <?php elseif ($widgetId === 'list_recent_jobs'): ?>
                    <div class="flex items-center justify-between mb-4">
                        <p class="label-mono text-[10px] text-secondary flex items-center">Presupuestos Recientes <?php echo dashboard_tooltip_trigger($dashboardTooltipMap['list_recent_jobs']); ?></p>
                        <button hx-get="router.php?view=imprenta_ops_trabajos" hx-target="#main-content" class="text-xs text-tertiary hover:underline">Ver todos</button>
                    </div>
                    <?php if (empty($stats['recent_jobs'])): ?>
                        <p class="text-sm text-secondary">No hay presupuestos creados aún.</p>
                    <?php else: ?>
                        <ul class="divide-y divide-secondary/10">
                            <?php foreach ($stats['recent_jobs'] as $job): ?>
                                <li class="py-2.5">
                                    <button type="button" hx-get="router.php?view=imprenta_ops_trabajo_detalle&id=<?php echo (int) $job['id']; ?>" hx-target="#main-content" hx-swap="innerHTML show:window:top" class="w-full text-left flex justify-between items-center group">
                                        <p class="text-sm text-primary group-hover:text-tertiary transition-colors truncate pr-4"><?php echo s((string) $job['title']); ?></p>
                                        <span class="text-xs text-secondary bg-secondary/5 px-2 py-0.5 rounded-full capitalize"><?php echo s(str_replace('_', ' ', $job['status'])); ?></span>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'list_active_orders'): ?>
                    <div class="flex items-center justify-between mb-4">
                        <p class="label-mono text-[10px] text-secondary flex items-center">Producción en Marcha <?php echo dashboard_tooltip_trigger($dashboardTooltipMap['list_active_orders']); ?></p>
                        <button hx-get="router.php?view=imprenta_ops_ordenes" hx-target="#main-content" class="text-xs text-tertiary hover:underline">Ir a Taller</button>
                    </div>
                    <?php if (empty($stats['active_orders'])): ?>
                        <p class="text-sm text-secondary">No hay órdenes en taller en este momento.</p>
                    <?php else: ?>
                        <ul class="divide-y divide-secondary/10">
                            <?php foreach ($stats['active_orders'] as $order): ?>
                                <li class="py-2.5">
                                    <button type="button" hx-get="router.php?view=imprenta_ops_ordenes" hx-target="#main-content" hx-swap="innerHTML show:window:top" class="w-full text-left flex justify-between items-center group">
                                        <div class="truncate pr-4">
                                            <p class="text-xs text-secondary mb-0.5"><?php echo s($order['order_number']); ?></p>
                                            <p class="text-sm text-primary group-hover:text-tertiary transition-colors truncate"><?php echo s($order['title']); ?></p>
                                        </div>
                                        <span class="text-xs text-amber-700 bg-amber-50 px-2 py-0.5 rounded-full capitalize whitespace-nowrap"><?php echo s(str_replace('_', ' ', $order['status'])); ?></span>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'quick_actions'): ?>
                    <div class="flex items-center justify-between mb-4">
                        <p class="label-mono text-[10px] text-secondary flex items-center">Acciones Rápidas <?php echo dashboard_tooltip_trigger($dashboardTooltipMap['quick_actions']); ?></p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <button hx-post="router.php?view=imprenta_ops_trabajos&action=create_draft" hx-target="#main-content" class="p-3 border border-secondary/15 rounded-lg text-left hover:border-tertiary/40 hover:bg-tertiary/5 transition-all group">
                            <p class="text-sm font-medium text-primary group-hover:text-tertiary">Nuevo Presupuesto</p>
                            <p class="text-xs text-secondary mt-1">Crear trabajo y cotizar componentes</p>
                        </button>
                        <button hx-get="router.php?view=imprenta_ops_ordenes" hx-target="#main-content" class="p-3 border border-secondary/15 rounded-lg text-left hover:border-tertiary/40 hover:bg-tertiary/5 transition-all group">
                            <p class="text-sm font-medium text-primary group-hover:text-tertiary">Ver Taller</p>
                            <p class="text-xs text-secondary mt-1">Órdenes en producción activa</p>
                        </button>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</div>
<script data-fragment-script="imprenta-ops-gridstack-v1">
(() => {
    const containerId = 'dashboard-layout';
    const breakpoint = () => matchMedia('(max-width:767px)').matches ? 'mobile' : (matchMedia('(max-width:1023px)').matches ? 'tablet' : 'desktop');
    const boot = () => window.CoreDashboardGrid.mount({
        containerId,
        scope: 'imprenta_ops_dashboard_main',
        layoutVersion: 2,
        labels: <?= json_encode($widgetLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        widgets: <?= json_encode($imprentaGridDefaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        defaultVisibleIds: <?= json_encode(array_keys($imprentaGridDefaults), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        initialBreakpoint: breakpoint(),
    });
    if (!document.getElementById(containerId)) return;
    const assets = window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function'
        ? Promise.all([window.CRMAssetLoader.load('gridstack'), window.CRMAssetLoader.load('dashboardGrid')])
        : Promise.resolve();
    assets
        .then(boot)
        .catch((error) => {
            console.error('[Imprenta grid]', error);
            const container = document.getElementById(containerId);
            if (container) { container.style.removeProperty('opacity'); container.style.removeProperty('pointer-events'); }
        });
})();
</script>
