<?php
/**
 * Dashboard operativo del módulo.
 *
 * Compuesto con el canvas editable y el renderer de gráficas del Core.
 */

require_once __DIR__ . '/../../../auth.php';

/** @var PDO $pdo */
$currentUser = auth_get_current_user($pdo);
require_once __DIR__ . '/../../../src/Modulos/GestorModulos.php';
$moduleManager = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__, 3));
$currentGroupId = (int) ($currentUser['group_id'] ?? 0);
if (!$moduleManager->tienePermiso('work_reports', 'work_reports_dashboard.ver_todos', $currentGroupId)) {
    // La misma entrada de módulo lleva a la bandeja de ejecución cuando el
    // grupo solo puede consultar sus propios partes.
    include __DIR__ . '/my_tasks.php';
    return;
}

$today = date('Y-m-d');
$weekEnd = date('Y-m-d', strtotime('+6 days'));
$statusLabels = [
    'draft' => 'Borrador',
    'assigned' => 'Asignada',
    'in_progress' => 'En curso',
    'under_review' => 'En revisión',
    'closed' => 'Cerrada',
    'cancelled' => 'Cancelada',
];
$statusColors = [
    'draft' => '#94a3b8',
    'assigned' => '#6366f1',
    'in_progress' => '#0ea5e9',
    'under_review' => '#f59e0b',
    'closed' => '#10b981',
    'cancelled' => '#ef4444',
];
$reportStatusLabels = [
    'pending' => 'Pendiente',
    'submitted' => 'Por revisar',
    'approved' => 'Aprobada',
];

$metrics = [
    'routes_today' => 0,
    'pending_points' => 0,
    'pending_deliveries' => 0,
    'drafts' => 0,
];
$planStatusCounts = array_fill_keys(array_keys($statusLabels), 0);
$reportStatusCounts = array_fill_keys(array_keys($reportStatusLabels), 0);
$upcomingByDate = [];
$recentPlans = [];

try {
    $metricStmt = $pdo->prepare(
        'SELECT
            (SELECT COUNT(*) FROM work_route_plans WHERE plan_date = :today_routes) AS routes_today,
            (SELECT COUNT(*)
             FROM work_route_plan_points point
             INNER JOIN work_route_plans plan ON plan.id = point.plan_id
             WHERE plan.plan_date >= :today_points AND point.status = \'pending\') AS pending_points,
            (SELECT COUNT(*) FROM work_reports WHERE status = \'submitted\') AS pending_deliveries,
            (SELECT COUNT(*) FROM work_route_plans WHERE status = \'draft\') AS drafts'
    );
    $metricStmt->execute([':today_routes' => $today, ':today_points' => $today]);
    $metrics = array_replace($metrics, $metricStmt->fetch(PDO::FETCH_ASSOC) ?: []);

    $statusStmt = $pdo->query('SELECT status, COUNT(*) AS total FROM work_route_plans GROUP BY status');
    foreach (($statusStmt ? $statusStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $status = (string) ($row['status'] ?? '');
        if (array_key_exists($status, $planStatusCounts)) {
            $planStatusCounts[$status] = (int) ($row['total'] ?? 0);
        }
    }

    $reportStmt = $pdo->query('SELECT status, COUNT(*) AS total FROM work_reports GROUP BY status');
    foreach (($reportStmt ? $reportStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $status = (string) ($row['status'] ?? '');
        if (array_key_exists($status, $reportStatusCounts)) {
            $reportStatusCounts[$status] = (int) ($row['total'] ?? 0);
        }
    }

    $upcomingStmt = $pdo->prepare(
        'SELECT plan_date, COUNT(*) AS total
         FROM work_route_plans
         WHERE plan_date BETWEEN :from_date AND :to_date
         GROUP BY plan_date
         ORDER BY plan_date ASC'
    );
    $upcomingStmt->execute([':from_date' => $today, ':to_date' => $weekEnd]);
    foreach ($upcomingStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $upcomingByDate[(string) $row['plan_date']] = (int) ($row['total'] ?? 0);
    }

    $recentStmt = $pdo->query(
        'SELECT plan.id, plan.plan_date, plan.title, plan.status,
            (SELECT COUNT(*) FROM work_route_plan_points point WHERE point.plan_id = plan.id) AS point_count,
            (SELECT COUNT(*) FROM work_route_plan_members member WHERE member.plan_id = plan.id) AS member_count
         FROM work_route_plans plan
         ORDER BY plan.plan_date DESC, plan.id DESC
         LIMIT 6'
    );
    $recentPlans = $recentStmt ? ($recentStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {
    // El dashboard conserva la navegación aunque el módulo aún no tenga datos instalados.
}

$upcomingLabels = [];
$upcomingValues = [];
for ($offset = 0; $offset < 7; $offset++) {
    $date = date('Y-m-d', strtotime('+' . $offset . ' days'));
    $upcomingLabels[] = date('d/m', strtotime($date));
    $upcomingValues[] = (int) ($upcomingByDate[$date] ?? 0);
}

$routeStatusChart = [
    'chart' => ['type' => 'donut', 'height' => 260],
    'series' => array_values($planStatusCounts),
    'labels' => array_map(static fn (string $status): string => $statusLabels[$status], array_keys($planStatusCounts)),
    'colors' => array_map(static fn (string $status): string => $statusColors[$status], array_keys($planStatusCounts)),
    'legend' => ['position' => 'bottom'],
];
$deliveryStatusChart = [
    'chart' => ['type' => 'donut', 'height' => 260],
    'series' => array_values($reportStatusCounts),
    'labels' => array_values($reportStatusLabels),
    'colors' => ['#94a3b8', '#f59e0b', '#10b981'],
    'legend' => ['position' => 'bottom'],
];
$upcomingRoutesChart = [
    'chart' => ['type' => 'bar', 'height' => 260],
    'series' => [['name' => 'Rutas', 'data' => $upcomingValues]],
    'xaxis' => ['categories' => $upcomingLabels],
    'colors' => ['#4366d9'],
    'plotOptions' => ['bar' => ['borderRadius' => 6, 'columnWidth' => '48%']],
    'dataLabels' => ['enabled' => true],
];

$dashboardAdminUrl = 'admin.php?view=work_reports_dashboard';
$dashboardRouterUrl = 'router.php?view=work_reports_dashboard';
$plannerAdminUrl = 'admin.php?view=work_reports_planner&plan_date=' . urlencode($today);
$plannerRouterUrl = 'router.php?view=work_reports_planner&plan_date=' . urlencode($today);
$historyAdminUrl = 'admin.php?view=work_reports_list';
$historyRouterUrl = 'router.php?view=work_reports_list';
$inboxAdminUrl = 'admin.php?view=work_reports_inbox';
$inboxRouterUrl = 'router.php?view=work_reports_inbox';
$workReportsKpiLinks = [
    'routes_today' => [$plannerAdminUrl, $plannerRouterUrl],
    'pending_points' => [$plannerAdminUrl, $plannerRouterUrl],
    'pending_deliveries' => [$inboxAdminUrl, $inboxRouterUrl],
    'drafts' => [$plannerAdminUrl, $plannerRouterUrl],
];
$templatesAdminUrl = 'admin.php?view=work_reports_admin';
$templatesRouterUrl = 'router.php?view=work_reports_admin';

$layoutContainerId = 'work-reports-dashboard-layout';
$workReportsGridLabels = [
    'work_reports_kpis' => 'Indicadores',
    'work_reports_route_status' => 'Estado de rutas',
    'work_reports_delivery_status' => 'Estado de entregas',
    'work_reports_upcoming' => 'Planificación próxima',
    'work_reports_recent' => 'Actividad reciente',
];
$workReportsGridDefaults = [
    'work_reports_kpis' => ['w' => 12, 'h' => 3, 'minW' => 4, 'minH' => 2, 'maxW' => 12, 'maxH' => 6, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'work_reports_route_status' => ['w' => 4, 'h' => 5, 'minW' => 3, 'minH' => 4, 'maxW' => 12, 'maxH' => 12, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'work_reports_delivery_status' => ['w' => 4, 'h' => 5, 'minW' => 3, 'minH' => 4, 'maxW' => 12, 'maxH' => 12, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'work_reports_upcoming' => ['w' => 4, 'h' => 5, 'minW' => 3, 'minH' => 4, 'maxW' => 12, 'maxH' => 12, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
    'work_reports_recent' => ['w' => 12, 'h' => 5, 'minW' => 4, 'minH' => 4, 'maxW' => 12, 'maxH' => 16, 'visible' => ['desktop' => true, 'tablet' => true, 'mobile' => true]],
];
?>

<div class="space-y-4">
    <?php $workReportsHeroExtraHtml = ''; ?>
    <?php
    $workReportsHeroActive = 'dashboard';
    $workReportsHeroTitle = 'Partes de trabajo';
    $workReportsHeroDescription = 'Seguimiento operativo de rutas, entregas y partes del equipo.';
    include __DIR__ . '/partials/module_hero.php';
    ?>

    <div class="flex flex-wrap items-center justify-end gap-2">
        <?php include __DIR__ . '/../../../views/partials/core_dashboard_grid_editor.php'; ?>
    </div>

    <div id="<?= s($layoutContainerId) ?>" data-ds-dashboard="1" data-ds-component="dashboard-layout" data-ds-module="work_reports" class="min-w-0" style="opacity:0;pointer-events:none;">
        <?php
        // Piloto "color donde importa mirar" (2026-09): "Paradas pendientes" y
        // "Entregas por revisar" emitian `data-ds-tone`, que rellena la tarjeta
        // entera con !important y le gana a `bg-surface`. Dos de cuatro tarjetas
        // pintadas por ser un corte de la lista -pendiente, por revisar- no son
        // ni direccion ni alarma: no hay umbral ni comparacion detras. Las cuatro
        // quedan con la misma superficie neutra y el enlace sigue igual.
        ?>
        <section data-layout-item="work_reports_kpis" data-layout-span-desktop="2" data-layout-span-tablet="2" data-layout-span-mobile="1" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <a href="<?= s($workReportsKpiLinks['routes_today'][0]) ?>" hx-get="<?= s($workReportsKpiLinks['routes_today'][1]) ?>" hx-target="#main-content" hx-push-url="<?= s($workReportsKpiLinks['routes_today'][0]) ?>" data-ds-widget-kind="kpi" class="block rounded-2xl border border-secondary/10 bg-surface p-4 shadow-xs transition hover:border-tertiary/30 hover:bg-neutral/20"><p class="label-mono text-[10px] uppercase text-secondary">Rutas de hoy</p><p class="mt-2 text-3xl font-display font-bold text-primary"><?= (int) $metrics['routes_today'] ?></p><p class="mt-1 text-xs text-secondary">Planificadas para <?= s(date('d/m/Y')) ?>.</p></a>
            <a href="<?= s($workReportsKpiLinks['pending_points'][0]) ?>" hx-get="<?= s($workReportsKpiLinks['pending_points'][1]) ?>" hx-target="#main-content" hx-push-url="<?= s($workReportsKpiLinks['pending_points'][0]) ?>" data-ds-widget-kind="kpi" class="block rounded-2xl border border-secondary/10 bg-surface p-4 shadow-xs transition hover:border-tertiary/30 hover:bg-neutral/20"><p class="label-mono text-[10px] uppercase text-secondary">Paradas pendientes</p><p class="mt-2 text-3xl font-display font-bold text-primary"><?= (int) $metrics['pending_points'] ?></p><p class="mt-1 text-xs text-secondary">Pendientes desde hoy.</p></a>
            <a href="<?= s($workReportsKpiLinks['pending_deliveries'][0]) ?>" hx-get="<?= s($workReportsKpiLinks['pending_deliveries'][1]) ?>" hx-target="#main-content" hx-push-url="<?= s($workReportsKpiLinks['pending_deliveries'][0]) ?>" data-ds-widget-kind="kpi" class="block rounded-2xl border border-secondary/10 bg-surface p-4 shadow-xs transition hover:border-tertiary/30 hover:bg-neutral/20"><p class="label-mono text-[10px] uppercase text-secondary">Entregas por revisar</p><p class="mt-2 text-3xl font-display font-bold text-primary"><?= (int) $metrics['pending_deliveries'] ?></p><p class="mt-1 text-xs text-secondary">Partes remitidos por el equipo.</p></a>
            <a href="<?= s($workReportsKpiLinks['drafts'][0]) ?>" hx-get="<?= s($workReportsKpiLinks['drafts'][1]) ?>" hx-target="#main-content" hx-push-url="<?= s($workReportsKpiLinks['drafts'][0]) ?>" data-ds-widget-kind="kpi" class="block rounded-2xl border border-secondary/10 bg-surface p-4 shadow-xs transition hover:border-tertiary/30 hover:bg-neutral/20"><p class="label-mono text-[10px] uppercase text-secondary">Borradores</p><p class="mt-2 text-3xl font-display font-bold text-primary"><?= (int) $metrics['drafts'] ?></p><p class="mt-1 text-xs text-secondary">Rutas pendientes de publicar.</p></a>
        </section>

        <section data-layout-item="work_reports_route_status" data-layout-span-desktop="1" data-layout-span-tablet="1" data-layout-span-mobile="1" data-ds-widget-kind="chart" class="rounded-2xl border border-secondary/10 bg-surface p-5 shadow-xs">
            <div class="mb-4 flex items-center justify-between gap-3"><h2 class="font-display text-lg font-bold text-primary">Estado de rutas</h2><span class="label-mono text-[10px] uppercase text-secondary">Global</span></div>
            <div data-crm-chart="echarts" data-chart-config="<?= s((string) json_encode($routeStatusChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" class="w-full"></div>
        </section>

        <section data-layout-item="work_reports_delivery_status" data-layout-span-desktop="1" data-layout-span-tablet="1" data-layout-span-mobile="1" data-ds-widget-kind="chart" class="rounded-2xl border border-secondary/10 bg-surface p-5 shadow-xs">
            <div class="mb-4 flex items-center justify-between gap-3"><h2 class="font-display text-lg font-bold text-primary">Estado de entregas</h2><a href="<?= s($inboxAdminUrl) ?>" hx-get="<?= s($inboxRouterUrl) ?>" hx-target="#main-content" hx-push-url="<?= s($inboxAdminUrl) ?>" class="label-mono text-[10px] uppercase text-tertiary">Abrir</a></div>
            <div data-crm-chart="echarts" data-chart-config="<?= s((string) json_encode($deliveryStatusChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" class="w-full"></div>
        </section>

        <section data-layout-item="work_reports_upcoming" data-layout-span-desktop="1" data-layout-span-tablet="1" data-layout-span-mobile="1" data-ds-widget-kind="chart" class="rounded-2xl border border-secondary/10 bg-surface p-5 shadow-xs">
            <div class="mb-4 flex items-center justify-between gap-3"><h2 class="font-display text-lg font-bold text-primary">Próximos siete días</h2><span class="label-mono text-[10px] uppercase text-secondary">Rutas</span></div>
            <div data-crm-chart="echarts" data-chart-config="<?= s((string) json_encode($upcomingRoutesChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" class="w-full"></div>
        </section>

        <section data-layout-item="work_reports_recent" data-layout-span-desktop="2" data-layout-span-tablet="2" data-layout-span-mobile="1" data-ds-widget-kind="list" class="rounded-2xl border border-secondary/10 bg-surface p-5 shadow-xs">
            <div class="mb-4 flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] uppercase text-secondary">Actividad reciente</p><h2 class="mt-1 font-display text-lg font-bold text-primary">Últimas rutas</h2></div><a href="<?= s($plannerAdminUrl) ?>" hx-get="<?= s($plannerRouterUrl) ?>" hx-target="#main-content" hx-push-url="<?= s($plannerAdminUrl) ?>" class="label-mono text-[10px] uppercase text-tertiary">Abrir planificador</a></div>
            <?php if ($recentPlans === []): ?>
                <p class="py-8 text-center text-sm text-secondary">Todavía no hay rutas creadas.</p>
            <?php else: ?>
                <div class="divide-y divide-secondary/10">
                    <?php foreach ($recentPlans as $route): ?>
                        <?php
                        $routeDate = (string) ($route['plan_date'] ?? $today);
                        $routeStatus = (string) ($route['status'] ?? 'draft');
                        $routeAdminUrl = 'admin.php?view=work_reports_planner&plan_date=' . urlencode($routeDate) . '&plan_id=' . (int) ($route['id'] ?? 0);
                        $routeRouterUrl = 'router.php?view=work_reports_planner&plan_date=' . urlencode($routeDate) . '&plan_id=' . (int) ($route['id'] ?? 0);
                        ?>
                        <a href="<?= s($routeAdminUrl) ?>" hx-get="<?= s($routeRouterUrl) ?>" hx-target="#main-content" hx-push-url="<?= s($routeAdminUrl) ?>" class="flex items-center justify-between gap-4 py-3 transition hover:bg-neutral/20">
                            <div class="min-w-0"><p class="truncate font-semibold text-primary"><?= s((string) (($route['title'] ?? '') ?: 'Ruta sin título')) ?></p><p class="mt-0.5 text-xs text-secondary"><?= s(date('d/m/Y', strtotime($routeDate))) ?> · <?= (int) ($route['point_count'] ?? 0) ?> destinos · <?= (int) ($route['member_count'] ?? 0) ?> personas</p></div>
                            <span class="shrink-0 rounded-full border border-secondary/15 bg-neutral px-2.5 py-1 label-mono text-[10px] uppercase text-primary"><?= s($statusLabels[$routeStatus] ?? 'Borrador') ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
<script data-fragment-script="work-reports-gridstack-v1">
(() => {
    const containerId = <?= json_encode($layoutContainerId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const breakpoint = () => matchMedia('(max-width:767px)').matches ? 'mobile' : (matchMedia('(max-width:1023px)').matches ? 'tablet' : 'desktop');
    const boot = () => window.CoreDashboardGrid.mount({
        containerId,
        scope: 'work_reports_dashboard',
        layoutVersion: 2,
        labels: <?= json_encode($workReportsGridLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        widgets: <?= json_encode($workReportsGridDefaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        defaultVisibleIds: <?= json_encode(array_keys($workReportsGridDefaults), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        initialBreakpoint: breakpoint(),
    });
    if (!document.getElementById(containerId)) return;
    const assets = window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function'
        ? Promise.all([window.CRMAssetLoader.load('gridstack'), window.CRMAssetLoader.load('dashboardGrid')])
        : Promise.resolve();
    assets
        .then(boot)
        .catch((error) => {
            console.error('[Work reports grid]', error);
            const container = document.getElementById(containerId);
            if (container) { container.style.removeProperty('opacity'); container.style.removeProperty('pointer-events'); }
        });
})();
</script>
