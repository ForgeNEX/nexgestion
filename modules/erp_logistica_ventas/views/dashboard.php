<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../../erp_logistica_envios/lib.php';

erp_sales_ensure_schema($pdo);
erp_shipping_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$dashboard = erp_sales_fetch_erp_dashboard_data($pdo);
$integrity = erp_sales_fetch_integrity_snapshot($pdo);
$summary = is_array($dashboard['summary'] ?? null) ? $dashboard['summary'] : [];
$dailySeries = is_array($dashboard['daily_series'] ?? null) ? $dashboard['daily_series'] : [];
$warehousePressure = is_array($dashboard['warehouse_pressure'] ?? null) ? $dashboard['warehouse_pressure'] : [];
$topProducts = is_array($dashboard['top_products'] ?? null) ? $dashboard['top_products'] : [];
$focus = is_array($dashboard['focus'] ?? null) ? $dashboard['focus'] : [];
$recentActivity = is_array($dashboard['recent_activity'] ?? null) ? $dashboard['recent_activity'] : [];
$integrityIssues = is_array($integrity['issues'] ?? null) ? $integrity['issues'] : [];

$baseAdminUrl = 'admin.php?view=erp_log_dashboard';
$baseRouteUrl = 'router.php?view=erp_log_dashboard';
$heroStyle = "background:linear-gradient(135deg, rgba(21,31,63,.98), rgba(37,99,235,.88)), radial-gradient(circle at top right, rgba(249,115,22,.25), transparent 30%), radial-gradient(circle at bottom left, rgba(59,130,246,.18), transparent 28%);";

$summaryCards = [
    [
        'label' => 'Pedidos en cola',
        'value' => (int) ($summary['orders_pipeline'] ?? 0),
        'meta' => number_format((float) ($summary['orders_pipeline_amount'] ?? 0), 2, ',', '.') . ' EUR',
        'href' => 'admin.php?view=erp_log_ventas_pedidos',
        'tone' => 'blue',
    ],
    [
        'label' => 'Reservas activas',
        'value' => (int) ($summary['reservations_active'] ?? 0),
        'meta' => (int) ($summary['stock_products'] ?? 0) . ' productos con saldo',
        'href' => 'admin.php?view=erp_log_alm_movimientos',
        'tone' => 'amber',
    ],
    [
        'label' => 'Expediciones activas',
        'value' => (int) ($summary['shipments_open'] ?? 0),
        'meta' => (int) ($summary['warranties_open'] ?? 0) . ' garantías abiertas',
        'href' => 'admin.php?view=erp_log_env_trazabilidad',
        'tone' => 'cyan',
    ],
    [
        'label' => 'Devoluciones abiertas',
        'value' => (int) ($summary['returns_open'] ?? 0),
        'meta' => (int) ($summary['tpv_today'] ?? 0) . ' ventas TPV hoy',
        'href' => 'admin.php?view=erp_log_ventas_devoluciones',
        'tone' => 'rose',
    ],
];

$quickLinks = [
    ['title' => 'Productos', 'view' => 'erp_log_cat_productos', 'icon' => 'package-open', 'desc' => 'Maestro, packs y tarifas'],
    ['title' => 'Stock', 'view' => 'erp_log_alm_stock', 'icon' => 'warehouse', 'desc' => 'Saldo vivo por almacén'],
    ['title' => 'Pedidos', 'view' => 'erp_log_ventas_pedidos', 'icon' => 'receipt-text', 'desc' => 'Pipeline comercial y reservas'],
    ['title' => 'Procesar envíos', 'view' => 'erp_log_env_procesar', 'icon' => 'truck', 'desc' => 'Expedición parcial por líneas'],
    ['title' => 'Devoluciones', 'view' => 'erp_log_ventas_devoluciones', 'icon' => 'rotate-ccw', 'desc' => 'Reentrada de stock y postventa'],
    ['title' => 'Fidelización', 'view' => 'erp_log_ventas_fidelizacion', 'icon' => 'award', 'desc' => 'Saldo de puntos por cliente'],
];

$seriesCounts = array_map(static fn(array $row): float => (float) ($row['orders_count'] ?? 0), $dailySeries);
$seriesAmounts = array_map(static fn(array $row): float => (float) ($row['orders_amount'] ?? 0), $dailySeries);
$maxCount = max(1.0, ...($seriesCounts ?: [1.0]));
$maxAmount = max(1.0, ...($seriesAmounts ?: [1.0]));

$sparkPoints = [];
$sparkCount = count($seriesCounts);
if ($sparkCount > 0) {
    foreach ($seriesCounts as $index => $value) {
        $x = $sparkCount === 1 ? 0 : ($index / max(1, $sparkCount - 1)) * 100;
        $ratio = $maxCount > 0 ? ($value / $maxCount) : 0;
        $y = 100 - ($ratio * 100);
        $sparkPoints[] = round($x, 2) . ',' . round($y, 2);
    }
}
$sparkPolyline = implode(' ', $sparkPoints);

$formatDateTime = static function (?string $value): string {
    if (!is_string($value) || trim($value) === '') {
        return '-';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m H:i', $ts) : $value;
};

$adminToRoute = static function (string $href): string {
    return str_replace('admin.php?', 'router.php?', $href);
};
?>

<style>
    .erpd-shell { max-width: 1540px; margin: 0 auto; }
    .erpd-hero {
        position: relative;
        overflow: hidden;
        border-radius: 1.5rem;
        border: 1px solid rgba(148,163,184,.12);
        background:
            radial-gradient(circle at top right, rgba(249,115,22,.22), transparent 28%),
            radial-gradient(circle at bottom left, rgba(34,197,94,.14), transparent 22%),
            linear-gradient(135deg, #172554 0%, #1d4ed8 55%, #2563eb 100%);
        color: #fff;
        box-shadow: 0 18px 44px rgba(29, 78, 216, .16);
    }
    .erpd-hero .erpd-hero-title,
    .erpd-hero .erpd-hero-copy p,
    .erpd-hero .erpd-hero-side p:not(.label-mono),
    .erpd-hero .erpd-hero-side .font-display,
    .erpd-hero .erpd-hero-pill,
    .erpd-hero .erpd-hero-pill .label-mono,
    .erpd-hero .erpd-hero-secondary-action,
    .erpd-hero .erpd-hero-ghost-action {
        color: #fff !important;
    }
    .erpd-hero-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1.5rem;
        align-items: end;
    }
    .erpd-hero-main {
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }
    .erpd-hero-copy {
        max-width: 52rem;
    }
    .erpd-hero-title {
        font-size: clamp(2.6rem, 4.8vw, 5.4rem);
        line-height: .94;
        letter-spacing: -.04em;
        max-width: 8ch;
        text-wrap: balance;
    }
    .erpd-hero-side {
        min-width: 0;
    }
    .erpd-hero-side-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .75rem;
    }
    @media (min-width: 1280px) {
        .erpd-hero-grid {
            grid-template-columns: minmax(0, 1.7fr) minmax(320px, .9fr);
        }
    }
    .erpd-card { background:#fff; border:1px solid rgba(148,163,184,.12); border-radius:1.25rem; box-shadow:0 10px 28px rgba(15,23,42,.06); }
    .erpd-card-soft { background:linear-gradient(180deg, rgba(255,255,255,.98), rgba(248,250,252,.96)); }
    .erpd-kpi-card { background:linear-gradient(180deg, rgba(255,255,255,.99), rgba(248,250,252,.97)); }
    .erpd-kpi-card--blue { background:linear-gradient(135deg, rgba(37,99,235,.12), rgba(255,255,255,.98)); }
    .erpd-kpi-card--amber { background:linear-gradient(135deg, rgba(245,158,11,.14), rgba(255,255,255,.98)); }
    .erpd-kpi-card--cyan { background:linear-gradient(135deg, rgba(6,182,212,.12), rgba(255,255,255,.98)); }
    .erpd-kpi-card--rose { background:linear-gradient(135deg, rgba(244,63,94,.12), rgba(255,255,255,.98)); }
    .erpd-chip { display:inline-flex; align-items:center; gap:.35rem; padding:.4rem .7rem; border-radius:999px; font-size:10px; letter-spacing:.08em; text-transform:uppercase; }
    .erpd-mono { font-size:10px; letter-spacing:.08em; text-transform:uppercase; color:#64748b; }
    .erpd-kpi { font-size:clamp(2rem, 2.4vw, 3rem); line-height:1; font-weight:800; color:#0f172a; }
    .erpd-table { width:100%; border-collapse:collapse; font-size:13px; }
    .erpd-table th { padding:14px 16px; text-align:left; font-size:10px; text-transform:uppercase; letter-spacing:.08em; color:#64748b; background:rgba(148,163,184,.10); }
    .erpd-table td { padding:14px 16px; border-top:1px solid rgba(148,163,184,.12); vertical-align:top; }
    .erpd-empty { min-height:180px; display:flex; align-items:center; justify-content:center; text-align:center; }
    .erpd-link-card:hover { border-color: rgba(45,212,191,.25); transform: translateY(-1px); }
    .erpd-link-card { transition: transform .16s ease, border-color .16s ease, background .16s ease; }
    .erpd-hero-pill {
        display: inline-flex;
        align-items: center;
        gap: .5rem;
        border-radius: 999px;
        border: 1px solid rgba(255,255,255,.18);
        background: rgba(255,255,255,.12);
        padding: .45rem .85rem;
        backdrop-filter: blur(8px);
    }
    .erpd-hero-copy p {
        color: rgba(255,255,255,.86) !important;
    }
    .erpd-hero-secondary-action {
        background: rgba(255,255,255,.96) !important;
        color: #172033 !important;
        box-shadow: 0 10px 24px rgba(15,23,42,.12);
    }
    .erpd-hero-ghost-action {
        border: 1px solid rgba(255,255,255,.18) !important;
        background: rgba(255,255,255,.12) !important;
        color: #fff !important;
        backdrop-filter: blur(8px);
    }
    .erpd-hero-side-card {
        border: 1px solid rgba(255,255,255,.14);
        background: rgba(255,255,255,.11);
        backdrop-filter: blur(10px);
    }
    .erpd-hero-side-card .label-mono {
        color: rgba(255,255,255,.68) !important;
    }
    .erpd-hero-side-card .erpd-hero-side-meta {
        color: rgba(255,255,255,.78) !important;
    }
</style>

<?php
$erpDashboardGridLabels = [
    'kpis' => 'KPIs operativos',
    'integrity' => 'Control de integridad',
    'incidents' => 'Incidencias',
    'focus' => 'Foco operativo',
    'pressure' => 'Presión por almacén',
    'pulse' => 'Pulso comercial',
    'top_products' => 'Top productos',
    'activity' => 'Actividad reciente',
    'quick_links' => 'Accesos directos',
];
$layoutContainerId = 'erp-dashboard-layout';
$erpDashboardGridDefaults = [
    'kpis' => ['w' => 12, 'h' => 3, 'minW' => 6, 'minH' => 3, 'maxW' => 12, 'maxH' => 8, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'integrity' => ['w' => 4, 'h' => 5, 'minW' => 3, 'minH' => 4, 'maxW' => 8, 'maxH' => 12, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'incidents' => ['w' => 8, 'h' => 5, 'minW' => 4, 'minH' => 4, 'maxW' => 12, 'maxH' => 14, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'focus' => ['w' => 4, 'h' => 5, 'minW' => 3, 'minH' => 4, 'maxW' => 8, 'maxH' => 12, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'pressure' => ['w' => 8, 'h' => 5, 'minW' => 4, 'minH' => 4, 'maxW' => 12, 'maxH' => 14, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'pulse' => ['w' => 8, 'h' => 5, 'minW' => 4, 'minH' => 4, 'maxW' => 12, 'maxH' => 14, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'top_products' => ['w' => 4, 'h' => 5, 'minW' => 3, 'minH' => 4, 'maxW' => 8, 'maxH' => 14, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'activity' => ['w' => 8, 'h' => 6, 'minW' => 4, 'minH' => 4, 'maxW' => 12, 'maxH' => 18, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'quick_links' => ['w' => 4, 'h' => 6, 'minW' => 3, 'minH' => 4, 'maxW' => 8, 'maxH' => 18, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
];
?>

<div class="erpd-shell space-y-6 animate-in fade-in slide-in-from-bottom-2 duration-500">
    <?php ob_start(); ?>
        <?php include __DIR__ . '/../../../views/partials/core_dashboard_grid_editor.php'; ?>
        <form method="post"
              action="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_run_integrity_audit'); ?>"
              hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_run_integrity_audit'); ?>"
              hx-target="#main-content"
              hx-swap="innerHTML"
              hx-push-url="<?php echo s($baseAdminUrl); ?>"
              hx-sync="#main-content:replace">
            <button type="submit" class="inline-flex items-center justify-center px-4 h-10 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">
                Ejecutar control ERP
            </button>
        </form>
        <a href="admin.php?view=erp_log_ventas_pedidos&open_create=order"
           hx-get="router.php?view=erp_log_ventas_pedidos&open_create=order"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="admin.php?view=erp_log_ventas_pedidos&open_create=order"
           class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/20 text-primary font-display font-bold text-sm uppercase tracking-tight">
            Nuevo pedido
        </a>
        <a href="admin.php?view=erp_log_env_procesar&open_create=shipment"
           hx-get="router.php?view=erp_log_env_procesar&open_create=shipment"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="admin.php?view=erp_log_env_procesar&open_create=shipment"
           class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/20 text-secondary label-mono text-[10px]">
            Procesar expedición
        </a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'dashboard';
        $moduleHeroTitle = 'Stock, ventas y envíos';
        $moduleHeroDescription = 'Entrada única para vigilar presión de almacén, pedidos pendientes, expediciones activas, devoluciones y actividad reciente sin perder la navegación inline del CRM.';
        include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php if ($actionOk === true): ?>
        <div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p>
        </div>
    <?php elseif ($actionError): ?>
        <div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div id="erp-dashboard-layout" class="min-w-0" style="opacity:0;pointer-events:none;">

        <section data-layout-item="kpis" data-layout-span-desktop="3" data-layout-span-tablet="2" data-layout-span-mobile="1" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
            <?php foreach ($summaryCards as $card): ?>
                <?php $routeHref = $adminToRoute((string) $card['href']); ?>
                <a href="<?php echo s((string) $card['href']); ?>"
                   hx-get="<?php echo s($routeHref); ?>"
                   hx-target="#main-content"
                   hx-swap="innerHTML"
                   hx-push-url="<?php echo s((string) $card['href']); ?>"
                   class="erpd-card erpd-card-soft erpd-kpi-card erpd-kpi-card--<?php echo s((string) ($card['tone'] ?? 'blue')); ?> erpd-link-card p-5">
                    <p class="erpd-mono"><?php echo s((string) $card['label']); ?></p>
                    <p class="mt-4 erpd-kpi font-display"><?php echo s((string) $card['value']); ?></p>
                    <p class="mt-2 text-sm text-secondary"><?php echo s((string) $card['meta']); ?></p>
                </a>
            <?php endforeach; ?>
        </section>

        <section data-layout-item="integrity" data-layout-span-desktop="1" data-layout-span-tablet="1" data-layout-span-mobile="1" class="erpd-card p-5">
            <p class="erpd-mono">Salud transaccional</p>
            <h3 class="text-xl font-display font-bold text-primary uppercase mt-1">Control de integridad</h3>
            <div class="mt-5 grid grid-cols-3 gap-3">
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4">
                    <p class="erpd-mono">Críticas</p>
                    <p class="mt-2 erpd-kpi font-display text-rose-600"><?php echo (int) ($integrity['critical_count'] ?? 0); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4">
                    <p class="erpd-mono">Avisos</p>
                    <p class="mt-2 erpd-kpi font-display text-amber-600"><?php echo (int) ($integrity['warning_count'] ?? 0); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4">
                    <p class="erpd-mono">Visibles</p>
                    <p class="mt-2 erpd-kpi font-display text-primary"><?php echo count($integrityIssues); ?></p>
                </div>
            </div>
            <div class="mt-5 rounded-2xl border border-secondary/10 bg-slate-50/70 px-4 py-4">
                <p class="text-sm text-secondary">Recalcula métricas derivadas por línea y deja visibles las incidencias que requieren criterio humano.</p>
            </div>
        </section>

        <section data-layout-item="incidents" data-layout-span-desktop="2" data-layout-span-tablet="2" data-layout-span-mobile="1" class="erpd-card overflow-hidden">
            <div class="px-5 py-5 border-b border-secondary/10 flex flex-col md:flex-row md:items-end justify-between gap-4">
                <div>
                    <p class="erpd-mono">Incidencias operativas</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Qué está incoherente ahora mismo</h3>
                </div>
                <span class="erpd-chip bg-primary/7 text-primary"><?php echo count($integrityIssues); ?> registros</span>
            </div>
            <div class="p-5 space-y-3">
                <?php if ($integrityIssues === []): ?>
                    <div class="rounded-2xl border border-dashed border-emerald-500/25 bg-emerald-500/5 px-4 py-8 erpd-empty">
                        <div>
                            <p class="font-display text-xl font-bold text-emerald-700 uppercase">Sin incoherencias visibles</p>
                            <p class="text-sm text-emerald-700/80 mt-2">Las líneas, reservas y expediciones no muestran desajustes en este chequeo.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($integrityIssues as $item): ?>
                        <?php
                        $routeHref = $adminToRoute((string) ($item['href'] ?? '#'));
                        $severity = (string) ($item['severity'] ?? 'warning');
                        $severityClass = $severity === 'critical' ? 'border-rose-500/20 bg-rose-500/5' : 'border-amber-500/20 bg-amber-500/5';
                        $badgeClass = $severity === 'critical' ? 'bg-rose-500/10 text-rose-700' : 'bg-amber-500/10 text-amber-700';
                        ?>
                        <a href="<?php echo s((string) ($item['href'] ?? '#')); ?>"
                           hx-get="<?php echo s($routeHref); ?>"
                           hx-target="#main-content"
                           hx-swap="innerHTML"
                           hx-push-url="<?php echo s((string) ($item['href'] ?? '#')); ?>"
                           class="block rounded-2xl border <?php echo s($severityClass); ?> px-4 py-4 hover:bg-white transition-colors">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="erpd-mono"><?php echo s((string) ($item['title'] ?? 'Incidencia')); ?></p>
                                    <p class="mt-2 font-display font-bold text-primary"><?php echo s((string) ($item['primary'] ?? '')); ?></p>
                                    <p class="mt-1 text-sm text-secondary"><?php echo s((string) ($item['detail'] ?? '')); ?></p>
                                </div>
                                <span class="erpd-chip <?php echo s($badgeClass); ?>"><?php echo s((string) ($item['badge'] ?? '')); ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <section data-layout-item="focus" data-layout-span-desktop="1" data-layout-span-tablet="1" data-layout-span-mobile="1" class="erpd-card p-5">
            <div class="flex items-end justify-between gap-3">
                <div>
                    <p class="erpd-mono">Foco operativo</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Qué exige atención</h3>
                </div>
                <a href="<?php echo s($baseAdminUrl); ?>" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="label-mono text-[10px] text-tertiary">Refrescar</a>
            </div>
            <div class="mt-5 space-y-3">
                <?php if ($focus === []): ?>
                    <div class="rounded-2xl border border-dashed border-secondary/15 bg-slate-50/70 px-4 py-5 erpd-empty">
                        <p class="erpd-mono text-secondary">Sin alertas críticas ahora mismo.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($focus as $item): ?>
                        <?php $routeHref = $adminToRoute((string) ($item['href'] ?? '#')); ?>
                        <a href="<?php echo s((string) ($item['href'] ?? '#')); ?>" hx-get="<?php echo s($routeHref); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s((string) ($item['href'] ?? '#')); ?>" class="block rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4 hover:border-tertiary/25 hover:bg-white transition-colors">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="erpd-mono"><?php echo s((string) ($item['title'] ?? 'Evento')); ?></p>
                                    <p class="mt-2 text-base font-display font-bold text-primary"><?php echo s((string) ($item['primary'] ?? '')); ?></p>
                                    <p class="mt-1 text-sm text-secondary"><?php echo s((string) ($item['secondary'] ?? '')); ?></p>
                                </div>
                                <span class="erpd-chip bg-primary/7 text-primary"><?php echo s((string) ($item['badge'] ?? '')); ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <section data-layout-item="pressure" data-layout-span-desktop="2" data-layout-span-tablet="2" data-layout-span-mobile="1" class="erpd-card overflow-hidden">
            <div class="px-5 py-5 border-b border-secondary/10 flex items-end justify-between gap-4">
                <div>
                    <p class="erpd-mono">Presión por almacén</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Stock vs reservas activas</h3>
                </div>
                <a href="admin.php?view=erp_log_alm_movimientos" hx-get="router.php?view=erp_log_alm_movimientos" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=erp_log_alm_movimientos" class="label-mono text-[10px] text-tertiary">Ir a movimientos</a>
            </div>
            <div class="p-5 space-y-4">
                <?php if ($warehousePressure === []): ?>
                    <div class="rounded-2xl border border-dashed border-secondary/15 bg-slate-50/70 px-4 py-6 erpd-empty">
                        <p class="erpd-mono text-secondary">Todavía no hay almacenes activos o saldos para analizar.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($warehousePressure as $item): ?>
                        <?php
                        $stockUnits = max(0.0, (float) ($item['stock_units'] ?? 0));
                        $reservedUnits = max(0.0, (float) ($item['reserved_units'] ?? 0));
                        $pressure = $stockUnits > 0 ? min(100.0, ($reservedUnits / $stockUnits) * 100.0) : ($reservedUnits > 0 ? 100.0 : 0.0);
                        ?>
                        <div class="rounded-2xl border border-secondary/10 bg-slate-50/75 px-4 py-4">
                            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                                <div>
                                    <p class="font-display font-bold text-primary uppercase"><?php echo s((string) ($item['name'] ?? 'Almacén')); ?></p>
                                    <p class="erpd-mono mt-1"><?php echo s((string) ($item['code'] ?? '')); ?></p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="erpd-chip bg-blue-500/10 text-blue-700"><?php echo s(erp_catalog_format_quantity($stockUnits, (int) ($item['quantity_precision'] ?? 2), (string) ($item['unit_symbol'] ?? 'ud'))); ?></span>
                                    <span class="erpd-chip bg-amber-500/10 text-amber-700"><?php echo s(erp_catalog_format_quantity($reservedUnits, (int) ($item['quantity_precision'] ?? 2), (string) ($item['unit_symbol'] ?? 'ud'))); ?> reservadas</span>
                                </div>
                            </div>
                            <div class="mt-4 h-3 rounded-full bg-slate-200 overflow-hidden">
                                <div class="h-full rounded-full bg-gradient-to-r from-orange-500 to-blue-500" style="width: <?php echo s(number_format($pressure, 2, '.', '')); ?>%;"></div>
                            </div>
                            <p class="text-xs text-secondary mt-2"><?php echo s(number_format($pressure, 2, ',', '.')); ?>% del saldo está comprometido por reservas activas.</p>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <section data-layout-item="pulse" data-layout-span-desktop="2" data-layout-span-tablet="2" data-layout-span-mobile="1" class="erpd-card overflow-hidden">
            <div class="px-5 py-5 border-b border-secondary/10 flex flex-col md:flex-row md:items-end justify-between gap-4">
                <div>
                    <p class="erpd-mono">Pulso comercial</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Últimos 7 días</h3>
                </div>
                <div class="text-sm text-secondary">
                    <span class="font-bold text-primary"><?php echo s(number_format(array_sum($seriesAmounts), 2, ',', '.')); ?> EUR</span>
                    <span class="mx-2 text-secondary/50">·</span>
                    <span><?php echo array_sum(array_map(static fn(array $row): int => (int) ($row['orders_count'] ?? 0), $dailySeries)); ?> pedidos</span>
                </div>
            </div>
            <div class="p-5 space-y-5">
                <div class="rounded-2xl border border-secondary/10 bg-slate-950 px-4 py-4 overflow-hidden">
                    <div class="flex items-center justify-between mb-3">
                        <p class="label-mono text-white/60">Tendencia de pedidos</p>
                        <span class="erpd-chip bg-white/10 text-white/80">7 días</span>
                    </div>
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="w-full h-44">
                        <defs>
                            <linearGradient id="erp-dashboard-line" x1="0" x2="1" y1="0" y2="0">
                                <stop offset="0%" stop-color="#F97316"></stop>
                                <stop offset="100%" stop-color="#60A5FA"></stop>
                            </linearGradient>
                        </defs>
                        <polyline fill="none" stroke="url(#erp-dashboard-line)" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" points="<?php echo s($sparkPolyline); ?>"></polyline>
                    </svg>
                </div>
                <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-3">
                    <?php foreach ($dailySeries as $item): ?>
                        <?php
                        $count = (float) ($item['orders_count'] ?? 0);
                        $amount = (float) ($item['orders_amount'] ?? 0);
                        $countHeight = max(8.0, ($count / $maxCount) * 100.0);
                        $amountHeight = max(8.0, ($amount / $maxAmount) * 100.0);
                        ?>
                        <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-3 py-3">
                            <div class="flex items-center justify-between mb-3">
                                <p class="erpd-mono"><?php echo s((string) ($item['label'] ?? '')); ?></p>
                                <span class="text-xs font-bold text-primary"><?php echo (int) $count; ?></span>
                            </div>
                            <div class="h-24 flex items-end gap-2">
                                <div class="w-1/2 rounded-t-lg bg-blue-500/85" style="height: <?php echo s(number_format($countHeight, 2, '.', '')); ?>%;"></div>
                                <div class="w-1/2 rounded-t-lg bg-orange-500/80" style="height: <?php echo s(number_format($amountHeight, 2, '.', '')); ?>%;"></div>
                            </div>
                            <p class="mt-3 text-xs text-secondary"><?php echo s(number_format($amount, 2, ',', '.')); ?> EUR</p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section data-layout-item="top_products" data-layout-span-desktop="1" data-layout-span-tablet="1" data-layout-span-mobile="1" class="erpd-card overflow-hidden">
            <div class="px-5 py-5 border-b border-secondary/10 flex items-end justify-between gap-4">
                <div>
                    <p class="erpd-mono">Rotación operativa</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Top productos</h3>
                </div>
                <a href="admin.php?view=erp_log_cat_productos" hx-get="router.php?view=erp_log_cat_productos" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=erp_log_cat_productos" class="label-mono text-[10px] text-tertiary">Abrir catálogo</a>
            </div>
            <div class="overflow-x-auto">
                <table class="erpd-table min-w-[560px]">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>SKU</th>
                            <th class="text-right">Vendidas</th>
                            <th class="text-right">Expedidas</th>
                            <th class="text-right">Devueltas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($topProducts === []): ?>
                            <tr><td colspan="5" class="text-center text-secondary py-10">Todavía no hay producto suficiente para ranking.</td></tr>
                        <?php else: ?>
                            <?php foreach ($topProducts as $item): ?>
                                <tr>
                                    <td><p class="font-display font-bold text-primary"><?php echo s((string) ($item['name'] ?? 'Producto')); ?></p></td>
                                    <td><span class="inline-flex rounded-full bg-primary/6 px-2.5 py-1 label-mono text-[10px] text-primary"><?php echo s((string) ($item['sku'] ?? '')); ?></span></td>
                                    <td class="text-right font-bold text-primary"><?php echo s(erp_catalog_format_quantity((float) ($item['sold_units'] ?? 0), (int) ($item['quantity_precision'] ?? 2), (string) ($item['unit_symbol'] ?? 'ud'))); ?></td>
                                    <td class="text-right text-secondary"><?php echo s(erp_catalog_format_quantity((float) ($item['shipped_units'] ?? 0), (int) ($item['quantity_precision'] ?? 2), (string) ($item['unit_symbol'] ?? 'ud'))); ?></td>
                                    <td class="text-right text-secondary"><?php echo s(erp_catalog_format_quantity((float) ($item['returned_units'] ?? 0), (int) ($item['quantity_precision'] ?? 2), (string) ($item['unit_symbol'] ?? 'ud'))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section data-layout-item="activity" data-layout-span-desktop="2" data-layout-span-tablet="2" data-layout-span-mobile="1" class="erpd-card overflow-hidden">
            <div class="px-5 py-5 border-b border-secondary/10 flex items-end justify-between gap-4">
                <div>
                    <p class="erpd-mono">Bitácora reciente</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Actividad cruzada del ERP</h3>
                </div>
            </div>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-0">
                <?php if ($recentActivity === []): ?>
                    <div class="px-5 py-10"><p class="erpd-mono">Sin actividad todavía.</p></div>
                <?php else: ?>
                    <?php foreach ($recentActivity as $item): ?>
                        <?php $routeHref = $adminToRoute((string) ($item['href'] ?? '#')); ?>
                        <a href="<?php echo s((string) ($item['href'] ?? '#')); ?>" hx-get="<?php echo s($routeHref); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s((string) ($item['href'] ?? '#')); ?>" class="flex items-center justify-between gap-4 px-5 py-4 border-t border-secondary/10 hover:bg-slate-50/70 transition-colors">
                            <div class="min-w-0">
                                <p class="erpd-mono"><?php echo s(mb_strtoupper((string) ($item['type'] ?? 'evento'), 'UTF-8')); ?></p>
                                <p class="mt-1 font-display font-bold text-primary"><?php echo s((string) ($item['ref'] ?? '')); ?></p>
                                <p class="mt-1 text-sm text-secondary"><?php echo s((string) ($item['meta'] ?? '')); ?></p>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="erpd-mono"><?php echo s($formatDateTime((string) ($item['created_at'] ?? ''))); ?></p>
                                <p class="text-xs text-tertiary mt-1">Abrir ficha</p>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <section data-layout-item="quick_links" data-layout-span-desktop="1" data-layout-span-tablet="1" data-layout-span-mobile="1" class="erpd-card p-5">
            <p class="erpd-mono">Acceso directo</p>
            <h3 class="text-xl font-display font-bold text-primary uppercase mt-1">Bloques del ERP</h3>
            <div class="mt-5 grid grid-cols-1 gap-3">
                <?php foreach ($quickLinks as $item): ?>
                    <?php
                    $href = 'admin.php?view=' . $item['view'];
                    $routeHref = 'router.php?view=' . $item['view'];
                    ?>
                    <a href="<?php echo s($href); ?>" hx-get="<?php echo s($routeHref); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($href); ?>" class="flex items-center gap-4 rounded-2xl border border-secondary/10 bg-slate-50/70 px-4 py-4 erpd-link-card">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-primary/8 text-primary">
                            <i data-core-icon="<?php echo s((string) $item['icon']); ?>" class="w-5 h-5"></i>
                        </span>
                        <span class="min-w-0">
                            <span class="block font-display font-bold text-primary uppercase tracking-tight"><?php echo s((string) $item['title']); ?></span>
                            <span class="block text-sm text-secondary mt-1"><?php echo s((string) $item['desc']); ?></span>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</div>
<script data-fragment-script="erp-logistica-gridstack-v1">
(() => {
    const containerId = <?= json_encode($layoutContainerId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const breakpoint = () => matchMedia('(max-width:767px)').matches ? 'mobile' : (matchMedia('(max-width:1023px)').matches ? 'tablet' : 'desktop');
    const boot = () => window.CoreDashboardGrid.mount({
        containerId,
        scope: 'erp_dashboard_main',
        layoutVersion: 2,
        labels: <?= json_encode($erpDashboardGridLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        widgets: <?= json_encode($erpDashboardGridDefaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        defaultVisibleIds: <?= json_encode(array_keys($erpDashboardGridDefaults), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        initialBreakpoint: breakpoint(),
    });
    if (!document.getElementById(containerId)) return;
    const assets = window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function'
        ? Promise.all([window.CRMAssetLoader.load('gridstack'), window.CRMAssetLoader.load('dashboardGrid')])
        : Promise.resolve();
    assets
        .then(boot)
        .catch((error) => {
            console.error('[ERP grid]', error);
            const container = document.getElementById(containerId);
            if (container) { container.style.removeProperty('opacity'); container.style.removeProperty('pointer-events'); }
        });
})();
</script>
