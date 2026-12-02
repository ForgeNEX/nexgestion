<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/dashboard.php - Dashboard configurable por widgets

/** @var PDO $pdo */
$stats = require __DIR__ . '/../actions/dashboard/stats.php';

$userId = isset($current_user_id) ? (int) $current_user_id : 0;
$groupNameRaw = strtolower(trim((string) ($current_user['group_name'] ?? '')));
$isAdminGroup = in_array($groupNameRaw, ['administrador', 'admin', 'administrator'], true);
$canViewUserWorkload = $isAdminGroup;
if (!$canViewUserWorkload && isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')) {
    $canViewUserWorkload = (bool) $gestor_modulos->tienePermiso('crm_core', 'usuarios.ver', isset($current_group_id) ? (int) $current_group_id : null);
}
$canViewTickets = $isAdminGroup;
if (!$canViewTickets && isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')) {
    $canViewTickets = (bool) $gestor_modulos->tienePermiso('crm_core', 'tickets.ver', isset($current_group_id) ? (int) $current_group_id : null);
}
if ($canViewTickets) {
    require_once __DIR__ . '/../src/Tickets/ticket_reads.php';
}
$canViewProspects = $isAdminGroup;
if (!$canViewProspects && isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')) {
    $canViewProspects = (bool) $gestor_modulos->tienePermiso('crm_core', 'prospectos.ver', isset($current_group_id) ? (int) $current_group_id : null);
}

$dashboardBlockedWidgetNeedles = ['intranet'];

$widgetCatalog = [
    'kpi_users' => ['label' => 'Usuarios', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_groups' => ['label' => 'Grupos', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_clients' => ['label' => 'Clientes', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_prospects' => ['label' => 'Leads', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_pending_tasks' => ['label' => 'Tareas pendientes', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_overdue_tasks' => ['label' => 'Tareas vencidas', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_tasks_today' => ['label' => 'Tareas para hoy', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_conversions_month' => ['label' => 'Conversiones del mes', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_new_leads_7d' => ['label' => 'Leads nuevos (7 días)', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_conversion_rate_total' => ['label' => 'Conversión total', 'kind' => 'kpi', 'span' => 'small'],
    'kpi_conversion_rate_30d' => ['label' => 'Conversión 30 días', 'kind' => 'kpi', 'span' => 'small'],
    'list_recent_tasks' => ['label' => 'Tareas por atender', 'kind' => 'list', 'span' => 'wide'],
    'list_recent_tickets' => ['label' => 'Tickets recientes', 'kind' => 'list', 'span' => 'wide'],
    'list_recent_leads' => ['label' => 'Leads recientes', 'kind' => 'list', 'span' => 'wide'],
    'quick_actions' => ['label' => 'Acciones rápidas', 'kind' => 'actions', 'span' => 'wide'],
    'funnel_conversion' => ['label' => 'Embudo conversión', 'kind' => 'chart', 'span' => 'wide'],
    'lead_evolution' => ['label' => 'Evolución comercial', 'kind' => 'chart', 'span' => 'wide'],
    'lead_response_latency' => ['label' => 'Respuesta de leads', 'kind' => 'chart', 'span' => 'wide'],
    'table_user_workload' => ['label' => 'Carga por usuario', 'kind' => 'table', 'span' => 'wide'],
    'health_ops' => ['label' => 'Salud operativa', 'kind' => 'health', 'span' => 'wide'],
    'conversion_attribution' => ['label' => 'Atribución de conversión', 'kind' => 'table', 'span' => 'wide'],
    'clients_by_type' => ['label' => 'Clientes por tipo', 'kind' => 'table', 'span' => 'wide'],
    'top_clients_interactions' => ['label' => 'Clientes con más interacciones', 'kind' => 'table', 'span' => 'wide'],
    'list_upcoming_tasks' => ['label' => 'Próximas tareas', 'kind' => 'list', 'span' => 'wide'],
];
if (!$canViewUserWorkload) {
    unset($widgetCatalog['table_user_workload']);
}
if (!$canViewTickets) {
    unset($widgetCatalog['list_recent_tickets']);
}
if (!$canViewProspects) {
    unset($widgetCatalog['list_recent_leads']);
}
$widgetMountPaths = [];

$dashboard_mounts = [];
if (isset($gestor_modulos) && method_exists($gestor_modulos, 'obtenerMontajes')) {
    $dashboard_mounts = $gestor_modulos->obtenerMontajes('dashboard.widgets', isset($current_group_id) ? (int) $current_group_id : null);
}
foreach ($dashboard_mounts as $mount) {
    $widgetId = strtolower(trim((string) ($mount['widget_id'] ?? $mount['id'] ?? '')));
    $widgetPath = (string) ($mount['path'] ?? '');
    $widgetTitle = strtolower(trim((string) ($mount['title'] ?? '')));
    if ($widgetId === '' || $widgetPath === '' || !is_file($widgetPath)) {
        continue;
    }
    $widgetSignature = $widgetId . ' ' . $widgetTitle . ' ' . strtolower(str_replace('\\', '/', $widgetPath));
    $skipDashboardWidget = false;
    foreach ($dashboardBlockedWidgetNeedles as $blockedNeedle) {
        if ($blockedNeedle !== '' && str_contains($widgetSignature, $blockedNeedle)) {
            $skipDashboardWidget = true;
            break;
        }
    }
    if ($skipDashboardWidget) {
        continue;
    }
    $widgetCatalog[$widgetId] = [
        'label' => (string) ($mount['title'] ?? $widgetId),
        'kind' => 'module',
        'span' => ((string) ($mount['size'] ?? 'small')) === 'wide' ? 'wide' : 'small',
        'module_mount' => $mount,
    ];
    $widgetMountPaths[$widgetId] = $widgetPath;
}

// DASHVIS-014: la primera visita es una bandeja de trabajo, no una repetición
// de los contadores ya presentes en la navegación. KPI, gráficas y análisis
// siguen disponibles desde Personalizar; las preferencias guardadas no se
// modifican. Si Tickets no está autorizado, su bloque se filtra más abajo con
// el catálogo y los restantes siguen siendo una composición útil. Acciones
// rápidas es una ayuda opcional: sólo se incorpora tras añadirla explícitamente.
$defaultWidgetIds = [
    'kpi_users',
    'kpi_groups',
    'kpi_pending_tasks',
    'kpi_overdue_tasks',
    'kpi_tasks_today',
    'kpi_conversions_month',
    'kpi_new_leads_7d',
    'kpi_conversion_rate_30d',
    'list_recent_tasks',
    'list_recent_tickets',
    'list_recent_leads',
];

$savedWidgetIds = [];
if ($userId > 0) {
    try {
        $stmt = $pdo->prepare('
            SELECT setting_value
            FROM user_settings
            WHERE user_id = :user_id
              AND setting_key = :setting_key
            LIMIT 1
        ');
        $stmt->execute([
            ':user_id' => $userId,
            ':setting_key' => 'ui_layout_dashboard_v1',
        ]);
        $raw = (string) $stmt->fetchColumn();
        if ($raw === '') {
            $stmt->execute([
                ':user_id' => $userId,
                ':setting_key' => 'dashboard_widgets',
            ]);
            $raw = (string) $stmt->fetchColumn();
        }
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $widgetId) {
                    $id = trim((string) $widgetId);
                    if ($id !== '' && isset($widgetCatalog[$id])) {
                        $savedWidgetIds[] = $id;
                    }
                }
                $savedWidgetIds = array_values(array_unique($savedWidgetIds));
            }
        }
    } catch (Throwable $e) {
        $savedWidgetIds = [];
    }
}

$activeWidgetIds = !empty($savedWidgetIds) ? $savedWidgetIds : $defaultWidgetIds;
$activeWidgetIds = array_values(array_filter($activeWidgetIds, static function (string $id) use ($widgetCatalog): bool {
    return isset($widgetCatalog[$id]);
}));
if (empty($activeWidgetIds)) {
    $activeWidgetIds = $defaultWidgetIds;
}

// El Dashboard principal conserva únicamente la visibilidad personalizada.
// Se resuelve en servidor para que los bloques ocultos no aparezcan durante
// unos milisegundos antes de que arranque el JavaScript tras un swap HTMX.
// La resolución vive en LayoutEngine::resolveSelection(), compartida con el
// mini dashboard de área; aquí `capacity = 0` conserva el modo abierto.
if ($userId > 0) {
    try {
        require_once __DIR__ . '/../src/Layout/LayoutEngine.php';
        $dashboardLayoutEngine = new \App\Layout\LayoutEngine($pdo);
        $activeWidgetIds = $dashboardLayoutEngine->resolveSelection(
            'dashboard_main',
            0,
            $userId,
            isset($current_group_id) ? (int) $current_group_id : null,
            array_keys($widgetCatalog),
            $activeWidgetIds,
            0,
            'desktop',
            ['kpi_conversion_rate_total'],
            4
        );
    } catch (Throwable $e) {
        // El catálogo y la preferencia legacy siguen siendo un fallback válido.
    }
}

$widgetLabels = [];
foreach ($widgetCatalog as $id => $meta) {
    $widgetLabels[$id] = (string) ($meta['label'] ?? $id);
}

$dashboardWidgetProfiles = [];
foreach ($widgetCatalog as $widgetId => $widgetMeta) {
    $kind = (string) ($widgetMeta['kind'] ?? 'module');
    $dashboardWidgetProfiles[$widgetId] = $kind === 'kpi'
        ? 'kpi'
        : ($kind === 'module' ? 'external' : 'panel');
}

$dashboardTodayDate = date('Y-m-d');
$dashboardSevenDaysAgo = date('Y-m-d H:i:s', strtotime('-7 days'));
$dashboardMonthStart = date('Y-m-01 00:00:00');
$dashboardNextMonthStart = date('Y-m-d H:i:s', strtotime('+1 month', strtotime($dashboardMonthStart)));
$dashboardKpiUrls = [
    'kpi_users' => 'router.php?view=usuarios',
    'kpi_groups' => 'router.php?view=grupos',
    'kpi_clients' => 'router.php?view=clientes&modo=lista',
    'kpi_prospects' => 'router.php?view=prospectos&modo=lista',
    'kpi_pending_tasks' => 'router.php?view=tareas&modo=lista',
    'kpi_overdue_tasks' => 'router.php?view=tareas&modo=lista&dashboard_preset=overdue',
    'kpi_tasks_today' => 'router.php?view=tareas&modo=lista&due_date=' . urlencode($dashboardTodayDate),
    'kpi_conversions_month' => 'router.php?view=prospectos&modo=lista&f_status=convertido&f_converted_from=' . urlencode($dashboardMonthStart) . '&f_converted_to=' . urlencode($dashboardNextMonthStart),
    'kpi_new_leads_7d' => 'router.php?view=prospectos&modo=lista&f_created_from=' . urlencode($dashboardSevenDaysAgo),
    'kpi_conversion_rate_total' => 'router.php?view=prospectos&modo=lista',
    'kpi_conversion_rate_30d' => 'router.php?view=prospectos&modo=lista&f_created_from=' . urlencode(date('Y-m-d H:i:s', strtotime('-30 days'))),
];
// La primitive sólo recibe histórico real calculado por el dominio. CoreKpiCard
// lo proyecta como sparkline ECharts y conserva la misma comparación textual.
$dashboardTrendFromSeries = static function (array $series, string $label): array {
    $values = array_values(array_map('floatval', $series));
    if (count($values) < 2) {
        return [];
    }
    $current = $values[count($values) - 1];
    $previous = $values[count($values) - 2];
    $delta = $current - $previous;

    return [
        'direction' => $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat'),
        'tone' => $delta > 0 ? 'success' : ($delta < 0 ? 'danger' : 'neutral'),
        'value' => ($delta > 0 ? '+' : '') . number_format($delta, 0, ',', '.'),
        'label' => $label,
        'series' => $values,
    ];
};
$dashboardEvolution = is_array($stats['lead_evolution_12w'] ?? null) ? $stats['lead_evolution_12w'] : [];
$dashboardLeadSeries = array_map(static fn (mixed $row): float => is_array($row) ? (float) ($row['leads'] ?? 0) : 0.0, $dashboardEvolution);
$dashboardConversionSeries = array_map(static fn (mixed $row): float => is_array($row) ? (float) ($row['converted'] ?? 0) : 0.0, $dashboardEvolution);
$dashboardRateSeries = array_map(static function (mixed $row): float {
    $leads = is_array($row) ? (float) ($row['leads'] ?? 0) : 0.0;
    $converted = is_array($row) ? (float) ($row['converted'] ?? 0) : 0.0;
    return $leads > 0 ? ($converted / $leads) * 100 : 0.0;
}, $dashboardEvolution);
$dashboardRateTotal = (float) ($stats['conversion_rate_total'] ?? 0);
$dashboardRate30 = (float) ($stats['conversion_rate_30d'] ?? 0);
$dashboardRateDelta = $dashboardRate30 - $dashboardRateTotal;
$dashboardRateTrendFallback = [
    'direction' => $dashboardRateDelta > 0 ? 'up' : ($dashboardRateDelta < 0 ? 'down' : 'flat'),
    'tone' => $dashboardRateDelta > 0 ? 'success' : ($dashboardRateDelta < 0 ? 'danger' : 'neutral'),
    'value' => ($dashboardRateDelta > 0 ? '+' : '') . number_format($dashboardRateDelta, 1, ',', '.') . ' pp',
    'label' => 'frente al histórico',
];
$dashboardRateTrend = $dashboardTrendFromSeries($dashboardRateSeries, 'pp frente a semana anterior') ?: $dashboardRateTrendFallback;
if (isset($dashboardRateTrend['value'])) {
    $dashboardRateTrend['value'] .= ' pp';
}
// Un mismo cálculo de tendencia alimenta la tarjeta ("Leads"/"Leads nuevos
// (7 días)" comparten serie) y, más abajo, el tono del widget: así el color
// del KPI nunca se decide dos veces con criterios distintos.
$dashboardLeadTrend = $dashboardTrendFromSeries($dashboardLeadSeries, 'Altas por semana');
$dashboardConversionTrend = $dashboardTrendFromSeries($dashboardConversionSeries, 'Conversiones por semana');
$dashboardTasksOverdue = (int) ($stats['tasks_overdue'] ?? 0);
$dashboardTasksToday = (int) ($stats['tasks_today'] ?? 0);
$dashboardRecentTasks = is_array($stats['recent_tasks'] ?? null) ? $stats['recent_tasks'] : [];
$dashboardRecentLeads = is_array($stats['recent_leads'] ?? null) ? $stats['recent_leads'] : [];
$dashboardRecentTickets = $canViewTickets && function_exists('tickets_recent_for_staff')
    ? tickets_recent_for_staff($pdo)
    : [];

// Receta contextual del Dashboard: un color de fondo sólo nace de una condición
// operativa ya calculada. No clasifica widgets por categoría ni usa éxito como
// decoración. La superficie queda neutra si no hay nada que priorizar.
$dashboardHasRecentLead = false;
foreach ($dashboardRecentLeads as $dashboardRecentLead) {
    $createdAt = strtotime((string) ($dashboardRecentLead['created_at_raw'] ?? ''));
    if ($createdAt !== false && $createdAt >= strtotime('-7 days')) {
        $dashboardHasRecentLead = true;
        break;
    }
}
$dashboardTicketContextTone = 'neutral';
foreach ($dashboardRecentTickets as $dashboardRecentTicket) {
    $priorityTone = ui_badge_state_tone('ticket_priority', (string) ($dashboardRecentTicket['priority'] ?? 'normal'));
    $statusTone = ui_badge_state_tone('ticket', (string) ($dashboardRecentTicket['status'] ?? 'open'));
    if ($priorityTone === 'danger') {
        $dashboardTicketContextTone = 'danger';
        break;
    }
    if ($priorityTone === 'warning' || $statusTone === 'warning') {
        $dashboardTicketContextTone = 'warning';
    } elseif ($dashboardTicketContextTone === 'neutral' && $statusTone === 'info') {
        $dashboardTicketContextTone = 'info';
    }
}
$dashboardWorkloadOverdue = 0;
$dashboardWorkloadPending = 0;
foreach ((array) ($stats['user_workload'] ?? []) as $dashboardWorkloadRow) {
    $dashboardWorkloadOverdue += (int) ($dashboardWorkloadRow['overdue'] ?? 0);
    $dashboardWorkloadPending += (int) ($dashboardWorkloadRow['pending'] ?? 0);
}
$dashboardWidgetContextTones = [
    'list_recent_tasks' => $dashboardTasksOverdue > 0 ? 'danger' : ($dashboardTasksToday > 0 ? 'warning' : (!empty($dashboardRecentTasks) ? 'info' : 'neutral')),
    'list_recent_tickets' => $dashboardTicketContextTone,
    'list_recent_leads' => $dashboardHasRecentLead ? 'info' : 'neutral',
    'table_user_workload' => $dashboardWorkloadOverdue > 0 ? 'danger' : ($dashboardWorkloadPending > 0 ? 'info' : 'neutral'),
];
$dashboardKpiCards = [
    'kpi_users' => ['label' => 'Usuarios', 'value' => (string) ((int) ($stats['total_users'] ?? 0))],
    'kpi_groups' => ['label' => 'Grupos', 'value' => (string) ((int) ($stats['total_groups'] ?? 0))],
    'kpi_clients' => [
        'label' => 'Clientes',
        'value' => (string) ((int) ($stats['total_clients'] ?? 0)),
        'href' => 'admin.php?view=clientes&modo=lista',
    ],
    'kpi_prospects' => [
        'label' => 'Leads',
        'value' => (string) ((int) ($stats['total_prospects'] ?? 0)),
        'trend' => $dashboardLeadTrend,
    ],
    'kpi_pending_tasks' => ['label' => 'Tareas pendientes', 'value' => (string) ((int) ($stats['pending_tasks'] ?? 0))],
    'kpi_overdue_tasks' => ['label' => 'Tareas vencidas', 'value' => (string) $dashboardTasksOverdue],
    'kpi_tasks_today' => ['label' => 'Tareas para hoy', 'value' => (string) ((int) ($stats['tasks_today'] ?? 0))],
    'kpi_conversions_month' => [
        'label' => 'Conversiones del mes',
        'value' => (string) ((int) ($stats['conversions_month'] ?? 0)),
        'trend' => $dashboardConversionTrend,
    ],
    'kpi_new_leads_7d' => [
        'label' => 'Leads nuevos (7 días)',
        'value' => (string) ((int) ($stats['prospects_new_7d'] ?? 0)),
        'trend' => $dashboardLeadTrend,
    ],
    'kpi_conversion_rate_total' => [
        'label' => 'Conversión total',
        'value' => number_format($dashboardRateTotal, 1, ',', '.'),
        'unit' => '%',
    ],
    'kpi_conversion_rate_30d' => [
        'label' => 'Conversión (últimos 30 días)',
        'value' => number_format($dashboardRate30, 1, ',', '.'),
        'unit' => '%',
        'trend' => $dashboardRateTrend,
    ],
];
// Piloto "color donde importa mirar" (2026-09): el tono deja de ser una
// paleta decorativa asignada por posición (antes: un color de los cinco
// pasteles por KPI, sin relación con su dato). Sólo lleva tono un KPI con una
// dirección real ya calculada arriba (trend.tone: sube = success, baja =
// danger, estable = neutral) o un estado de alarma explícito por umbral
// ("Tareas vencidas" > 0 es siempre peor, nunca mejor, así que no depende de
// dirección sino de presencia). El resto no tiene comparación calculada por
// el dominio, así que no inventa tendencia: se queda neutral (borde sutil,
// sin acento) en vez de "subir siempre es bueno".
$dashboardKpiTones = [
    'kpi_users' => 'neutral',
    'kpi_groups' => 'neutral',
    'kpi_clients' => 'neutral',
    'kpi_prospects' => (string) ($dashboardLeadTrend['tone'] ?? 'neutral'),
    'kpi_pending_tasks' => 'neutral',
    'kpi_overdue_tasks' => $dashboardTasksOverdue > 0 ? 'danger' : 'neutral',
    'kpi_tasks_today' => 'neutral',
    'kpi_conversions_month' => (string) ($dashboardConversionTrend['tone'] ?? 'neutral'),
    'kpi_new_leads_7d' => (string) ($dashboardLeadTrend['tone'] ?? 'neutral'),
    'kpi_conversion_rate_total' => 'neutral',
    'kpi_conversion_rate_30d' => (string) ($dashboardRateTrend['tone'] ?? 'neutral'),
];
foreach ($dashboardKpiCards as $dashboardKpiId => &$dashboardKpiCard) {
    $dashboardKpiCard['id'] = $dashboardKpiId;
    $dashboardKpiCard['tone'] = (string) ($dashboardKpiTones[$dashboardKpiId] ?? 'neutral');
    $dashboardKpiCard['hx'] = [
        'get' => $dashboardKpiUrls[$dashboardKpiId],
        'target' => '#main-content',
        'swap' => 'innerHTML',
    ];
}
unset($dashboardKpiCard);
?>

<div data-ds-dashboard="1" data-dashboard-visual="elevated-hierarchy" class="dashboard-main-view space-y-6 min-w-0">
    <?php
        // CRMUI-030: el título de página y sus acciones usan la geometría
        // editorial `hero-canvas` de CoreHero. La piel transparente es global;
        // no se crea ni se ajusta un hero paralelo para Dashboard.
        $moduleHeroActionsHtml = '';
        $moduleHeroKey = 'dashboard';
        $moduleHeroTitle = 'Dashboard';
        $moduleHeroDescription = 'Seguimiento comercial y operativo en tiempo real.';
        $moduleHeroSectionClass = 'dashboard-module-hero';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
    ?>

    <div data-dashboard-controls="1" class="flex items-center justify-end gap-2 -mb-1">
        <div class="flex" data-context-guide-slot></div>
        <div class="nxg-dashboard-editor" data-core-dashboard-grid-editor="1">
            <button type="button" data-dashboard-grid-toggle="1" class="core-icon-trigger" title="Elegir widgets" aria-label="Elegir widgets">
                <i <?php echo function_exists('core_icon_attrs') ? core_icon_attrs('pencil') : 'data-core-icon="pencil" aria-hidden="true" data-core-icon-stroke="1.9"'; ?>></i>
            </button>
            <div data-dashboard-grid-panel="1" class="hidden fixed z-[2500] nxg-dashboard-editor__panel">
                <div class="flex items-start justify-between gap-3">
                    <div><p class="label-mono text-[10px] text-secondary">Dashboard personal</p><p class="text-sm text-primary font-semibold">Elige los bloques que quieres ver.</p></div>
                    <button type="button" data-dashboard-grid-close="1" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" aria-label="Cerrar">×</button>
                </div>
                <p class="text-xs text-secondary">Puedes quitar un bloque o cambiarlo por otro del catálogo. Las acciones sólo aparecen mientras personalizas.</p>
                <div class="flex items-center justify-between gap-3">
                    <p class="label-mono text-[10px] text-secondary">Bloques ocultos</p>
                    <button type="button" data-dashboard-grid-show-all="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Mostrar todos</button>
                </div>
                <ul data-dashboard-grid-widgets="1" class="space-y-2"></ul>
                <p data-dashboard-grid-status="1" class="label-mono text-[10px] text-secondary" role="status"></p>
            </div>
        </div>
    </div>

    <div id="dashboard-layout" data-ds-component="dashboard-layout" data-dashboard-layout-mode="selection" data-dashboard-kpi-columns="4" class="min-w-0">
        <?php foreach (['kpi', 'panel', 'external'] as $dashboardLayoutGroup): ?>
            <div data-dashboard-layout-group="<?php echo s($dashboardLayoutGroup); ?>">
        <?php foreach (array_keys($widgetCatalog) as $widgetId): ?>
            <?php
            $meta = $widgetCatalog[$widgetId] ?? null;
            if (!$meta) {
                continue;
            }
            $widgetProfile = (string) ($dashboardWidgetProfiles[$widgetId] ?? 'external');
            if ($widgetProfile !== $dashboardLayoutGroup) {
                continue;
            }
            $kind = (string) ($meta['kind'] ?? '');
            $isKpiWidget = $kind === 'kpi';
            // CRMUI-054 evita `data-ds-tone`: ese mecanismo llena toda la
            // tarjeta con `!important` y no debe expresar categorías. El KPI
            // conserva su acento lateral; los pocos paneles operativos que
            // tienen una condición real usan la receta contextual tenue.
            // Un KPI usa el acento lateral de su receta propia. Un panel sólo
            // recibe acento cuando el dominio ha calculado una situación real;
            // `contextual` deja ese tono en una superficie tenue y limitada al
            // Dashboard, nunca en un pastel categórico global.
            $widgetTone = $isKpiWidget
                ? (string) ($dashboardKpiTones[$widgetId] ?? 'neutral')
                : (string) ($dashboardWidgetContextTones[$widgetId] ?? '');
            $widgetToneAttr = $widgetTone !== ''
                ? ' data-ds-accent="' . s($widgetTone) . '"'
                : '';
            $widgetSurfaceAttr = !$isKpiWidget && $widgetTone !== '' && $widgetTone !== 'neutral'
                ? ' data-ds-surface="contextual"'
                : '';
            // Superficie, radio y densidad pertenecen a Theme V2
            // (`#dashboard-layout` en assets/css/theme-runtime-v2.css). La vista no
            // declara color, borde, sombra ni padding.
            $articleClass = 'nxg-dashboard__widget';
            $isWidgetVisible = in_array($widgetId, $activeWidgetIds, true);
            $isRecentLeadsWidget = $widgetId === 'list_recent_leads';
            ?>
            <article
                data-layout-item="<?php echo s($widgetId); ?>"
                <?php echo $isRecentLeadsWidget ? 'data-dashboard-recent-leads="1"' : ''; ?>
                data-ds-widget-kind="<?php echo s($kind !== '' ? $kind : 'module'); ?>"
                data-ds-layout-profile="<?php echo s($widgetProfile); ?>"
                <?php echo $widgetToneAttr; ?>
                <?php echo $widgetSurfaceAttr; ?>
                class="<?php echo s($articleClass); ?> min-w-0"
                <?php echo $isWidgetVisible ? '' : ' hidden'; ?>
            >
                <?php if ($isKpiWidget): ?>
                    <?php
                    $coreKpiCard = $dashboardKpiCards[$widgetId] ?? [];
                    include __DIR__ . '/partials/core_kpi_card.php';
                    unset($coreKpiCard);
                    ?>
                <?php elseif ($widgetId === 'funnel_conversion'): ?>
                    <?php
                    $funnelTotal = is_array($stats['funnel_total'] ?? null) ? $stats['funnel_total'] : [];
                    $funnel30d = is_array($stats['funnel_30d'] ?? null) ? $stats['funnel_30d'] : [];
                    $funnelCategories = ['Nuevos leads', 'Contactados', 'Calificados', 'Convertidos'];
                    $funnelTotalSeries = [
                        (int) ($funnelTotal['new_leads'] ?? 0),
                        (int) ($funnelTotal['contacted'] ?? 0),
                        (int) ($funnelTotal['qualified'] ?? 0),
                        (int) ($funnelTotal['converted'] ?? 0),
                    ];
                    $funnel30Series = [
                        (int) ($funnel30d['new_leads'] ?? 0),
                        (int) ($funnel30d['contacted'] ?? 0),
                        (int) ($funnel30d['qualified'] ?? 0),
                        (int) ($funnel30d['converted'] ?? 0),
                    ];
                    $funnelChartConfig = [
                        'type' => 'bar',
                        'height' => 300,
                        // El embudo dejo de mezclar azul y morado saturados en el
                        // piloto; los hexadecimales locales que quedaron ahora se
                        // piden por NOMBRE a la paleta unica de
                        // `assets/js/core-echarts.js`, que los resuelve desde los
                        // tokens Theme V2 del tema activo. "Total" es la serie que
                        // ordena el embudo (tinta) y "30d" su contexto (gris).
                        'colors' => ['ink', 'neutral'],
                        'series' => [
                            ['name' => 'Total', 'data' => $funnelTotalSeries],
                            ['name' => '30d', 'data' => $funnel30Series],
                        ],
                        'categories' => $funnelCategories,
                        'plotOptions' => ['bar' => ['horizontal' => true, 'borderRadius' => 4, 'barHeight' => '58%']],
                        'dataLabels' => ['enabled' => true],
                        'stroke' => ['width' => 1, 'curve' => 'straight'],
                    ];
                    ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Embudo de conversión</p>
                        <div class="nxg-widget__meta nxg-widget__meta--stacked">
                            <span>Tasa total: <?php echo number_format((float) ($stats['conversion_rate_total'] ?? 0), 1, ',', '.'); ?>%</span>
                            <span>Tasa 30d: <?php echo number_format((float) ($stats['conversion_rate_30d'] ?? 0), 1, ',', '.'); ?>%</span>
                        </div>
                    </div>
                    <div
                        data-crm-chart="echarts"
                        data-crm-chart-fill="1"
                        data-chart-config="<?php echo s((string) json_encode($funnelChartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                        class="w-full"
                    ></div>
                    <div class="grid grid-cols-2 gap-2 mt-3">
                        <?php
                        $funnelUrls = [
                            0 => 'router.php?view=prospectos&modo=lista',
                            1 => 'router.php?view=prospectos&modo=lista&f_status=contactado',
                            2 => 'router.php?view=prospectos&modo=lista&f_status=calificado',
                            3 => 'router.php?view=prospectos&modo=lista&f_status=convertido',
                        ];
                        ?>
                        <?php foreach ($funnelCategories as $idx => $label): ?>
                            <?php $funnelUrl = (string) ($funnelUrls[$idx] ?? 'router.php?view=prospectos&modo=lista'); ?>
                            <button type="button" hx-get="<?php echo s($funnelUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" class="rounded-md border border-secondary/10 px-3 py-2 bg-neutral/20 text-left hover:border-tertiary/30 transition-all">
                                <p class="label-mono text-[9px] text-secondary"><?php echo s($label); ?></p>
                                <p class="text-sm font-semibold text-primary mt-1"><?php echo (int) ($funnelTotalSeries[$idx] ?? 0); ?> <span class="text-secondary font-normal">/ 30d <?php echo (int) ($funnel30Series[$idx] ?? 0); ?></span></p>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php elseif ($widgetId === 'lead_evolution'): ?>
                    <?php
                    $leadEvolutionRows = is_array($stats['lead_evolution_12w'] ?? null) ? $stats['lead_evolution_12w'] : [];
                    $leadEvolutionLabels = [];
                    $leadEvolutionLeads = [];
                    $leadEvolutionConversions = [];
                    foreach ($leadEvolutionRows as $row) {
                        $leadEvolutionLabels[] = (string) ($row['label'] ?? '');
                        $leadEvolutionLeads[] = (int) ($row['leads'] ?? 0);
                        $leadEvolutionConversions[] = (int) ($row['converted'] ?? 0);
                    }
                    $leadEvolutionChartConfig = [
                        'type' => 'bar',
                        'height' => 260,
                        'categories' => $leadEvolutionLabels,
                        // Leads es la serie principal (acento) y Conversiones el
                        // resultado que se busca (estado de exito). Nombres de la
                        // paleta unica, no hexadecimales: el tema activo decide.
                        'colors' => ['accent', 'positive'],
                        'series' => [
                            ['name' => 'Leads creados', 'data' => $leadEvolutionLeads],
                            ['name' => 'Conversiones', 'data' => $leadEvolutionConversions],
                        ],
                        'plotOptions' => ['bar' => ['borderRadius' => 4, 'columnWidth' => '56%']],
                        'dataLabels' => ['enabled' => false],
                        'legend' => ['position' => 'bottom'],
                    ];
                    ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Evolución comercial</p>
                        <p class="nxg-widget__meta">12 semanas</p>
                    </div>
                    <div
                        data-crm-chart="echarts"
                        data-crm-chart-fill="1"
                        data-chart-config="<?php echo s((string) json_encode($leadEvolutionChartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                        class="w-full"
                    ></div>
                    <p class="label-mono text-[9px] text-secondary mt-2">Las conversiones se sitúan en la semana en que quedaron registradas.</p>
                <?php elseif ($widgetId === 'table_user_workload'): ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Carga de trabajo por usuario</p>
                        <p class="nxg-widget__meta">Pendientes, vencidas y completadas esta semana</p>
                    </div>
                    <?php $workloadRows = is_array($stats['user_workload'] ?? null) ? $stats['user_workload'] : []; ?>
                    <?php if (empty($workloadRows)): ?>
                        <?php
                        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'No hay datos de carga disponibles.', 'class' => 'core-state--compact'];
                        include __DIR__ . '/partials/core_state.php';
                        unset($coreState);
                        ?>
                    <?php else: ?>
                        <?php
                        $workloadChartRows = array_slice($workloadRows, 0, 8);
                        $workloadCategories = [];
                        $workloadPendingSeries = [];
                        $workloadOverdueSeries = [];
                        $workloadCompletedSeries = [];
                        $workloadPendingTotal = 0;
                        $workloadOverdueTotal = 0;
                        $workloadCompletedTotal = 0;
                        foreach ($workloadChartRows as $row) {
                            $workloadCategories[] = (string) ($row['user_name'] ?? 'Usuario');
                            $workloadPendingSeries[] = (int) ($row['pending'] ?? 0);
                            $workloadOverdueSeries[] = (int) ($row['overdue'] ?? 0);
                            $workloadCompletedSeries[] = (int) ($row['completed_week'] ?? 0);
                            $workloadPendingTotal += (int) ($row['pending'] ?? 0);
                            $workloadOverdueTotal += (int) ($row['overdue'] ?? 0);
                            $workloadCompletedTotal += (int) ($row['completed_week'] ?? 0);
                        }
                        $workloadChartConfig = [
                            'type' => 'bar',
                            'height' => 300,
                            'categories' => $workloadCategories,
                            // Mismo mapeo semantico que los totales de abajo
                            // (data-ds-accent="info|danger|success"), pedido por
                            // nombre a la paleta unica en vez de por hexadecimal.
                            'colors' => ['info', 'negative', 'positive'],
                            'plotOptions' => ['bar' => ['horizontal' => true, 'borderRadius' => 6]],
                            'series' => [
                                ['name' => 'Pendientes', 'data' => $workloadPendingSeries, 'stack' => 'workload'],
                                ['name' => 'Vencidas', 'data' => $workloadOverdueSeries, 'stack' => 'workload'],
                                ['name' => 'Completadas', 'data' => $workloadCompletedSeries, 'stack' => 'workload'],
                            ],
                            'dataLabels' => ['enabled' => false],
                            'legend' => ['position' => 'bottom'],
                        ];
                        ?>
                        <div
                            data-crm-chart="echarts"
                            data-chart-config="<?php echo s((string) json_encode($workloadChartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                            class="w-full"
                        ></div>
                        <div class="grid grid-cols-3 gap-2 mt-3 mb-3">
                            <div class="rounded-md border border-secondary/10 px-3 py-2">
                                <p class="label-mono text-[9px] text-secondary">Pendientes</p>
                                <p class="text-lg font-semibold" data-ds-accent="info" data-ds-accent-role="value"><?php echo $workloadPendingTotal; ?></p>
                            </div>
                            <div class="rounded-md border border-secondary/10 px-3 py-2">
                                <p class="label-mono text-[9px] text-secondary">Vencidas</p>
                                <p class="text-lg font-semibold" data-ds-accent="<?php echo $workloadOverdueTotal > 0 ? 'danger' : 'neutral'; ?>" data-ds-accent-role="value"><?php echo $workloadOverdueTotal; ?></p>
                            </div>
                            <div class="rounded-md border border-secondary/10 px-3 py-2">
                                <p class="label-mono text-[9px] text-secondary">Completadas</p>
                                <p class="text-lg font-semibold" data-ds-accent="success" data-ds-accent-role="value"><?php echo $workloadCompletedTotal; ?></p>
                            </div>
                        </div>
                        <?php
                        // MD4-020: la tabla desplazable se sustituye por un resumen
                        // compacto de altura natural. Cada fila abre el listado de
                        // Tareas ya filtrado por su responsable (`assignee_id`), que
                        // es donde vive el detalle completo.
                        $workloadTotalUsers = count($workloadRows);
                        ?>
                        <div class="nxg-widget__summary">
                            <div class="nxg-summary-row nxg-summary-row--head">
                                <span class="nxg-summary-row__name">Usuario</span>
                                <span class="nxg-summary-row__value">Pend.</span>
                                <span class="nxg-summary-row__value">Venc.</span>
                                <span class="nxg-summary-row__value">Compl.</span>
                            </div>
                            <?php foreach ($workloadChartRows as $row): ?>
                                <?php
                                $workloadUserId = (int) ($row['user_id'] ?? 0);
                                $pending = (int) ($row['pending'] ?? 0);
                                $overdue = (int) ($row['overdue'] ?? 0);
                                $completedWeek = (int) ($row['completed_week'] ?? 0);
                                $workloadUserName = (string) ($row['user_name'] ?? 'Usuario');
                                $workloadUrl = 'router.php?view=tareas&modo=lista&search=&status=&start_date=&due_date=&label_id=0&assignee_id=' . $workloadUserId . '&category_id=0&cursor=&cursor_dir=next';
                                $workloadRowTone = $overdue > 0 ? 'danger' : ($pending > 0 ? 'info' : 'neutral');
                                ?>
                                <?php if ($workloadUserId > 0): ?>
                                    <button type="button" data-dashboard-context-row data-ds-accent="<?php echo s($workloadRowTone); ?>" class="nxg-summary-row" hx-get="<?php echo s($workloadUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" title="<?php echo s($workloadUserName); ?>">
                                <?php else: ?>
                                    <div data-dashboard-context-row data-ds-accent="<?php echo s($workloadRowTone); ?>" class="nxg-summary-row">
                                <?php endif; ?>
                                    <span class="nxg-summary-row__name"><?php echo s($workloadUserName); ?></span>
                                    <span class="nxg-summary-row__value"><?php echo $pending; ?></span>
                                    <span class="nxg-summary-row__value" data-ds-accent="<?php echo $overdue > 0 ? 'danger' : 'neutral'; ?>" data-ds-accent-role="value"><?php echo $overdue; ?></span>
                                    <span class="nxg-summary-row__value" data-ds-accent="success" data-ds-accent-role="value"><?php echo $completedWeek; ?></span>
                                <?php if ($workloadUserId > 0): ?>
                                    </button>
                                <?php else: ?>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($workloadTotalUsers > count($workloadChartRows)): ?>
                            <p class="nxg-widget__note">Se muestran los <?php echo count($workloadChartRows); ?> responsables con más carga de <?php echo $workloadTotalUsers; ?>.</p>
                        <?php endif; ?>
                        <button type="button" class="nxg-widget__footlink" hx-get="router.php?view=tareas&modo=lista" hx-target="#main-content" hx-swap="innerHTML">Ver todas las tareas</button>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'lead_response_latency'): ?>
                    <?php
                    $avgResponseHours = (float) ($stats['lead_response_avg_hours_30d'] ?? 0.0);
                    $responseSamples = (int) ($stats['lead_response_samples_30d'] ?? 0);
                    // CRMUI-055: sin muestras, la ausencia se disfrazaba con
                    // array_fill(0, 30, 0.0), una serie de relleno que dibujaba
                    // una gráfica plana de 30 días con aspecto real. La condición
                    // real es si hubo alguna muestra en la ventana de 30 días;
                    // sin ella, el widget usa el estado vacío compartido en vez
                    // de una gráfica que miente.
                    $leadResponseHasData = $responseSamples > 0;
                    $dailyResponse = is_array($stats['lead_response_daily_30d'] ?? null) ? $stats['lead_response_daily_30d'] : [];
                    $dailyPoints = [];
                    $dailyLabels = [];
                    foreach ($dailyResponse as $item) {
                        $dayAvg = (float) ($item['avg_hours'] ?? 0.0);
                        if ($dayAvg < 0) {
                            $dayAvg = 0.0;
                        }
                        $dailyPoints[] = $dayAvg;
                        $rawDate = trim((string) ($item['date'] ?? ''));
                        $dailyLabels[] = $rawDate !== '' ? date('d/m', strtotime($rawDate) ?: time()) : '';
                    }
                    $responseChartConfig = [
                        'type' => 'area',
                        'height' => 220,
                        'series' => [
                            ['name' => 'Horas', 'data' => $dailyPoints],
                        ],
                        'categories' => $dailyLabels,
                        'stroke' => ['width' => 2.5, 'curve' => 'smooth'],
                        'fill' => ['type' => 'gradient', 'gradient' => ['shadeIntensity' => 0.2, 'opacityFrom' => 0.35, 'opacityTo' => 0.02]],
                        'dataLabels' => ['enabled' => false],
                    ];
                    ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Tiempo de primera respuesta (30 días)</p>
                        <p class="nxg-widget__meta">Muestras: <?php echo $responseSamples; ?></p>
                    </div>
                    <?php if ($leadResponseHasData): ?>
                        <p class="text-3xl font-display font-bold" data-ds-accent="info" data-ds-accent-role="value">
                            <?php echo number_format($avgResponseHours, 1, ',', '.'); ?>h
                        </p>
                        <p class="nxg-widget__note mb-3">Promedio desde creación del lead hasta primera actualización de etapa.</p>
                        <div
                            data-crm-chart="echarts"
                            data-crm-chart-fill="1"
                            data-chart-config="<?php echo s((string) json_encode($responseChartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                            class="w-full"
                        ></div>
                        <div class="flex items-center justify-between mt-2">
                            <p class="label-mono text-[9px] text-secondary">Hace 30 días</p>
                            <p class="label-mono text-[9px] text-secondary">Hoy</p>
                        </div>
                    <?php else: ?>
                        <?php
                        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin muestras de primera respuesta en los últimos 30 días.', 'class' => 'core-state--compact'];
                        include __DIR__ . '/partials/core_state.php';
                        unset($coreState);
                        ?>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'health_ops'): ?>
                    <?php
                    $healthOps = is_array($stats['health_ops'] ?? null) ? $stats['health_ops'] : [];
                    $workerStatus = strtolower(trim((string) ($healthOps['worker_status'] ?? 'unknown')));
                    $workerErrors = (int) ($healthOps['worker_errors'] ?? 0);
                    $workerProcessed = (int) ($healthOps['worker_processed'] ?? 0);
                    $workerBacklog = (int) ($healthOps['worker_backlog'] ?? 0);
                    $workerLastRun = trim((string) ($healthOps['worker_last_run'] ?? ''));
                    $clientsTotal = (int) ($healthOps['clients_total'] ?? 0);
                    $clientsLowHealth = (int) ($healthOps['clients_low_health'] ?? 0);
                    $healthAvg = (float) ($healthOps['health_avg'] ?? 0.0);
                    $statusAccent = 'neutral';
                    if ($workerStatus === 'ok' || $workerStatus === 'healthy') {
                        $statusAccent = 'success';
                    } elseif ($workerStatus === 'warning') {
                        $statusAccent = 'warning';
                    } elseif ($workerStatus === 'error' || $workerStatus === 'failed') {
                        $statusAccent = 'danger';
                    }
                    // CRMUI-055: en esta instalación `job_monitor_snapshots` y
                    // `client_health_snapshots` están vacías (el worker de cron
                    // que las alimenta no ha corrido), así que el panel mostraba
                    // siempre Worker UNKNOWN y 0/0/0.0 con aspecto de dato real.
                    // La condición real es si hay una última ejecución del worker
                    // o al menos un cliente con snapshot calculado.
                    $healthOpsHasData = $workerLastRun !== '' || $clientsTotal > 0;
                    ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Salud operativa</p>
                        <button hx-get="router.php?view=configuracion&section=configuracion_api" hx-target="#main-content" hx-push-url="admin.php?view=configuracion&section=configuracion_api" class="nxg-widget__footlink" style="margin-block-start:0">Abrir salud</button>
                    </div>
                    <?php if ($healthOpsHasData): ?>
                        <div class="grid grid-cols-2 gap-2 mb-3">
                            <div class="rounded-md border border-secondary/10 px-3 py-2">
                                <p class="label-mono text-[9px] text-secondary">Worker</p>
                                <p class="text-sm font-semibold" data-ds-accent="<?php echo s($statusAccent); ?>" data-ds-accent-role="value"><?php echo s($workerStatus !== '' ? strtoupper($workerStatus) : 'UNKNOWN'); ?></p>
                            </div>
                            <div class="rounded-md border border-secondary/10 px-3 py-2">
                                <p class="label-mono text-[9px] text-secondary">Backlog</p>
                                <p class="text-sm font-semibold text-primary"><?php echo $workerBacklog; ?></p>
                            </div>
                            <div class="rounded-md border border-secondary/10 px-3 py-2">
                                <p class="label-mono text-[9px] text-secondary">Procesados (tick)</p>
                                <p class="text-sm font-semibold text-primary"><?php echo $workerProcessed; ?></p>
                            </div>
                            <div class="rounded-md border border-secondary/10 px-3 py-2">
                                <p class="label-mono text-[9px] text-secondary">Errores (tick)</p>
                                <p class="text-sm font-semibold" data-ds-accent="<?php echo $workerErrors > 0 ? 'danger' : 'success'; ?>" data-ds-accent-role="value"><?php echo $workerErrors; ?></p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <button type="button" hx-get="router.php?view=clientes&modo=lista" hx-target="#main-content" hx-swap="innerHTML" class="rounded-md border border-secondary/10 px-3 py-2 text-left hover:border-tertiary/30 transition-all">
                                <p class="label-mono text-[9px] text-secondary">Clientes monitorizados</p>
                                <p class="text-sm font-semibold text-primary"><?php echo $clientsTotal; ?></p>
                            </button>
                            <button type="button" hx-get="router.php?view=clientes&modo=lista&insight=health_low" hx-target="#main-content" hx-swap="innerHTML" class="rounded-md border border-secondary/10 px-3 py-2 text-left hover:border-tertiary/30 transition-all">
                                <p class="label-mono text-[9px] text-secondary">Riesgo alto (score &lt; 50)</p>
                                <p class="text-sm font-semibold" data-ds-accent="<?php echo $clientsLowHealth > 0 ? 'danger' : 'success'; ?>" data-ds-accent-role="value"><?php echo $clientsLowHealth; ?></p>
                            </button>
                            <div class="rounded-md border border-secondary/10 px-3 py-2">
                                <p class="label-mono text-[9px] text-secondary">Score medio</p>
                                <p class="text-sm font-semibold text-primary"><?php echo number_format($healthAvg, 1, ',', '.'); ?></p>
                            </div>
                        </div>
                        <p class="nxg-widget__note">
                            Última ejecución: <?php echo s($workerLastRun !== '' ? $workerLastRun : 'sin datos'); ?>
                        </p>
                    <?php else: ?>
                        <?php
                        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin datos de salud operativa: el worker aún no ha generado una instantánea.', 'class' => 'core-state--compact'];
                        include __DIR__ . '/partials/core_state.php';
                        unset($coreState);
                        ?>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'conversion_attribution'): ?>
                    <?php
                    $attr = is_array($stats['conversion_attribution'] ?? null) ? $stats['conversion_attribution'] : [];
                    $attrTotal = (int) ($attr['total'] ?? 0);
                    $attrAvgDays = (float) ($attr['avg_days'] ?? 0.0);
                    $attrRevenueCents = (int) ($attr['revenue_total_cents'] ?? 0);
                    $attrRows = is_array($attr['by_source'] ?? null) ? $attr['by_source'] : [];
                    ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Atribución de conversión</p>
                        <p class="nxg-widget__meta">Total: <?php echo $attrTotal; ?> · Media: <?php echo number_format($attrAvgDays, 1, ',', '.'); ?> días · ROI base: €<?php echo number_format($attrRevenueCents / 100, 2, ',', '.'); ?></p>
                    </div>
                    <?php if (empty($attrRows)): ?>
                        <?php
                        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin datos de atribución todavía.', 'class' => 'core-state--compact'];
                        include __DIR__ . '/partials/core_state.php';
                        unset($coreState);
                        ?>
                    <?php else: ?>
                        <?php
                        $attrRouteMap = [
                            'google_ads' => 'router.php?view=prospectos&modo=ads_google',
                            'google' => 'router.php?view=prospectos&modo=ads_google',
                            'ads_google' => 'router.php?view=prospectos&modo=ads_google',
                            'ticket' => 'router.php?view=tickets',
                            'tickets' => 'router.php?view=tickets',
                            'manual' => 'router.php?view=prospectos&modo=lista',
                            'crm' => 'router.php?view=prospectos&modo=lista',
                            'web' => 'router.php?view=prospectos&modo=lista',
                            'formulario' => 'router.php?view=prospectos&modo=lista',
                        ];
                        ?>
                        <?php
                        // MD4-020: resumen compacto de altura natural en lugar de la
                        // tabla con `min-width` y scroll horizontal. La fila completa
                        // abre el destino ya declarado por `$attrRouteMap`, donde vive
                        // el detalle por fuente.
                        $attrSummaryRows = array_slice($attrRows, 0, 6);
                        $attrMaxTotal = 1;
                        foreach ($attrSummaryRows as $row) {
                            $attrMaxTotal = max($attrMaxTotal, (int) ($row['total'] ?? 0));
                        }
                        ?>
                        <div class="nxg-widget__summary">
                            <div class="nxg-summary-row nxg-summary-row--head">
                                <span class="nxg-summary-row__name">Fuente</span>
                                <span class="nxg-summary-row__value">Conv.</span>
                                <span class="nxg-summary-row__value">Días m.</span>
                                <span class="nxg-summary-row__value">Ingresos</span>
                            </div>
                            <?php foreach ($attrSummaryRows as $row): ?>
                                <?php
                                $sourceTypeRaw = strtolower(trim((string) ($row['source_type'] ?? 'manual')));
                                $attrOpenUrl = (string) ($attrRouteMap[$sourceTypeRaw] ?? 'router.php?view=prospectos&modo=lista');
                                $attrRowTotal = (int) ($row['total'] ?? 0);
                                $attrRowPct = max(0.0, min(100.0, ($attrRowTotal * 100.0) / $attrMaxTotal));
                                $attrRowLabel = (string) ($row['source_type'] ?? 'manual');
                                ?>
                                <button type="button" class="nxg-summary-row" hx-get="<?php echo s($attrOpenUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" title="Abrir <?php echo s($attrRowLabel); ?>">
                                    <span class="nxg-summary-row__name"><?php echo s($attrRowLabel); ?></span>
                                    <span class="nxg-summary-row__value"><?php echo $attrRowTotal; ?></span>
                                    <span class="nxg-summary-row__value"><?php echo number_format((float) ($row['avg_days'] ?? 0), 1, ',', '.'); ?></span>
                                    <span class="nxg-summary-row__value">€<?php echo number_format(((int) ($row['revenue_cents'] ?? 0)) / 100, 2, ',', '.'); ?></span>
                                    <span class="nxg-summary-row__track"><span class="nxg-summary-row__fill" style="width: <?php echo number_format($attrRowPct, 2, '.', ''); ?>%"></span></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <?php if (count($attrRows) > count($attrSummaryRows)): ?>
                            <p class="nxg-widget__note">Se muestran las <?php echo count($attrSummaryRows); ?> fuentes con más conversiones de <?php echo count($attrRows); ?>.</p>
                        <?php endif; ?>
                        <button type="button" class="nxg-widget__footlink" hx-get="router.php?view=prospectos&modo=lista&f_status=convertido" hx-target="#main-content" hx-swap="innerHTML">Ver conversiones</button>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'clients_by_type'): ?>
                    <?php $clientTypes = is_array($stats['client_types'] ?? null) ? $stats['client_types'] : []; ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Clientes por tipo</p>
                        <button hx-get="router.php?view=clientes&modo=lista" hx-target="#main-content" class="nxg-widget__footlink" style="margin-block-start:0">Ver clientes</button>
                    </div>
                    <?php if (empty($clientTypes)): ?>
                        <?php
                        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin datos de tipología de clientes.', 'class' => 'core-state--compact'];
                        include __DIR__ . '/partials/core_state.php';
                        unset($coreState);
                        ?>
                    <?php else: ?>
                        <?php
                        $totalTypeClients = 0;
                        foreach ($clientTypes as $row) { $totalTypeClients += (int) ($row['total'] ?? 0); }
                        // "Clientes por tipo" SÍ necesita distinguir segmentos, pero
                        // una categoría no es una dirección buena/mala: toma una
                        // rampa de un solo matiz en vez de un color por tipo. El
                        // piloto la mezclaba aquí en PHP a partir de un hex copiado
                        // del token; ahora la pide por nombre (`ramp`) y la calcula
                        // la paleta única de `assets/js/core-echarts.js`, que lee el
                        // acento del tema activo y la dimensiona al número de
                        // segmentos. Un cambio de tema ya no deja este donut atrás.
                        $typeLabels = [];
                        $typeTotals = [];
                        foreach ($clientTypes as $row) {
                            $typeLabels[] = (string) ($row['label'] ?? 'Sin tipo');
                            $typeTotals[] = (int) ($row['total'] ?? 0);
                        }
                        $clientTypesChartConfig = [
                            'type' => 'donut',
                            'height' => 260,
                            'series' => $typeTotals,
                            'labels' => $typeLabels,
                            'colors' => ['ramp'],
                            'plotOptions' => ['pie' => ['donut' => ['size' => '68%']]],
                            'legend' => ['position' => 'bottom'],
                            'dataLabels' => ['enabled' => true],
                        ];
                        ?>
                        <div class="nxg-widget__split">
                            <div class="rounded-md border border-secondary/10 p-2">
                                <div
                                    data-crm-chart="echarts"
                                    data-chart-config="<?php echo s((string) json_encode($clientTypesChartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                                    class="w-full"
                                ></div>
                                <p class="text-center text-xl font-display font-bold text-primary -mt-2"><?php echo $totalTypeClients; ?></p>
                                <p class="text-center label-mono text-[9px] text-secondary">TOTAL CLIENTES</p>
                            </div>
                            <div class="space-y-2">
                                <?php foreach ($clientTypes as $idx => $row): ?>
                                <?php
                                $rowTotal = (int) ($row['total'] ?? 0);
                                $rowPct = $totalTypeClients > 0 ? round(($rowTotal * 100) / $totalTypeClients, 1) : 0.0;
                                // El donut lo pinta la paleta unica en <canvas>; esta
                                // barrita es HTML y SI resuelve `var()`, asi que
                                // reproduce el mismo paso de la rampa con
                                // `color-mix()` sobre los mismos tokens (misma
                                // formula que `ramp()` en core-echarts.js: del tono
                                // pleno al 42%). Ni un hexadecimal, y el tema activo
                                // manda en los dos sitios a la vez.
                                $rampSteps = max(1, count($clientTypes));
                                $rampWeight = $rampSteps > 1
                                    ? 100.0 - (58.0 * ($idx / ($rampSteps - 1)))
                                    : 100.0;
                                $color = sprintf(
                                    'color-mix(in srgb, var(--ds-component-chart-seriesprimary, var(--ds-semantic-data-series-1, var(--color-tertiary, #2F63D9))) %s%%, var(--ds-component-chart-tooltipbackground, var(--color-surface, #FFFFFF)))',
                                    rtrim(rtrim(number_format($rampWeight, 2, '.', ''), '0'), '.')
                                );
                                $clientType = trim((string) ($row['type'] ?? ''));
                                $clientTypeUrl = $clientType !== '' && $clientType !== 'sin_tipo'
                                    ? 'router.php?view=clientes&modo=lista&client_type=' . urlencode($clientType)
                                    : '';
                                ?>
                                    <?php if ($clientTypeUrl !== ''): ?>
                                        <button type="button" hx-get="<?php echo s($clientTypeUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" class="block w-full rounded-md border border-secondary/10 px-3 py-2 bg-neutral/20 text-left hover:border-tertiary/30 transition-all">
                                    <?php else: ?>
                                        <div class="rounded-md border border-secondary/10 px-3 py-2 bg-neutral/20">
                                    <?php endif; ?>
                                        <div class="flex items-center justify-between gap-3">
                                            <p class="text-xs font-semibold text-primary"><?php echo s((string) ($row['label'] ?? 'Sin tipo')); ?></p>
                                            <p class="label-mono text-[9px] text-secondary"><?php echo $rowTotal; ?> · <?php echo number_format($rowPct, 1, ',', '.'); ?>%</p>
                                        </div>
                                        <div class="mt-2 h-1.5 rounded bg-neutral">
                                            <div class="h-full rounded" style="width: <?php echo (float) max(0, min(100, $rowPct)); ?>%; background: <?php echo s($color); ?>;"></div>
                                        </div>
                                    <?php if ($clientTypeUrl !== ''): ?>
                                        </button>
                                    <?php else: ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'top_clients_interactions'): ?>
                    <?php $topClientsInteractions = is_array($stats['top_clients_interactions'] ?? null) ? $stats['top_clients_interactions'] : []; ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Clientes con más interacciones</p>
                        <button hx-get="router.php?view=clientes&modo=lista" hx-target="#main-content" class="nxg-widget__footlink" style="margin-block-start:0">Abrir listado</button>
                    </div>
                    <?php if (empty($topClientsInteractions)): ?>
                        <?php
                        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Aún no hay interacciones registradas.', 'class' => 'core-state--compact'];
                        include __DIR__ . '/partials/core_state.php';
                        unset($coreState);
                        ?>
                    <?php else: ?>
                        <?php
                        $maxInteractions = 1;
                        $interactionCategories = [];
                        $interactionSeries = [];
                        foreach ($topClientsInteractions as $row) {
                            $maxInteractions = max($maxInteractions, (int) ($row['interactions_total'] ?? 0));
                            $interactionCategories[] = (string) ($row['client_name'] ?? 'Cliente');
                            $interactionSeries[] = (int) ($row['interactions_total'] ?? 0);
                        }
                        $interactionsChartConfig = [
                            'type' => 'bar',
                            'height' => 300,
                            'categories' => $interactionCategories,
                            // Serie unica sin estado bueno/malo: acento de marca,
                            // no una categoria mas del arcoiris.
                            'colors' => ['accent'],
                            'plotOptions' => ['bar' => ['horizontal' => true, 'borderRadius' => 6]],
                            'series' => [
                                ['name' => 'Interacciones', 'data' => $interactionSeries, 'barMaxWidth' => 18],
                            ],
                            'dataLabels' => ['enabled' => true],
                            'legend' => ['show' => false],
                        ];
                        ?>
                        <div
                            data-crm-chart="echarts"
                            data-chart-config="<?php echo s((string) json_encode($interactionsChartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                            class="w-full mb-3"
                        ></div>
                        <div class="space-y-2">
                            <?php foreach ($topClientsInteractions as $row): ?>
                                <?php
                                $clientId = (int) ($row['client_id'] ?? 0);
                                $clientName = (string) ($row['client_name'] ?? 'Cliente');
                                $interactionsTotal = (int) ($row['interactions_total'] ?? 0);
                                $lastInteractionAt = (string) ($row['last_interaction_at'] ?? 'Sin fecha');
                                $rowPct = max(0.0, min(100.0, ($interactionsTotal * 100.0) / $maxInteractions));
                                $clientDetailUrl = 'router.php?view=clientes&modo=detalle&id=' . $clientId;
                                ?>
                                <div class="rounded-md border border-secondary/10 px-3 py-2 bg-neutral/20">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="text-primary text-xs font-semibold truncate">
                                            <?php if ($clientId > 0): ?>
                                                <button type="button" hx-get="<?php echo s($clientDetailUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" class="text-left hover:underline truncate"><?php echo s($clientName); ?></button>
                                            <?php else: ?>
                                                <?php echo s($clientName); ?>
                                            <?php endif; ?>
                                        </div>
                                        <p class="label-mono text-[9px] text-secondary"><?php echo $interactionsTotal; ?></p>
                                    </div>
                                    <div class="mt-2 h-1.5 rounded bg-neutral">
                                        <div class="h-full rounded nxg-summary-row__fill" style="width: <?php echo $rowPct; ?>%;"></div>
                                    </div>
                                    <p class="label-mono text-[9px] text-secondary mt-1">Última: <?php echo s($lastInteractionAt); ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'list_recent_tasks'): ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Tareas por atender</p>
                        <button hx-get="router.php?view=tareas&modo=lista&reset_view=1" hx-target="#main-content" class="nxg-widget__footlink" style="margin-block-start:0">Ver todas</button>
                    </div>
                    <?php $recentTasks = $dashboardRecentTasks; ?>
                    <?php if (empty($recentTasks)): ?>
                        <?php
                        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'No hay tareas pendientes.', 'class' => 'core-state--compact'];
                        include __DIR__ . '/partials/core_state.php';
                        unset($coreState);
                        ?>
                    <?php else: ?>
                        <ul class="space-y-2">
                            <?php foreach ($recentTasks as $task): ?>
                                <?php $taskOpenUrl = 'router.php?view=tareas&modo=lista&reset_view=1&task_id=' . (int) ($task['id'] ?? 0); ?>
                                <?php $taskDueTone = (string) ($task['due_tone'] ?? 'neutral'); ?>
                                <li data-dashboard-context-row data-ds-accent="<?php echo s($taskDueTone); ?>" class="border border-secondary/10 rounded-md px-3 py-2">
                                    <button type="button" hx-get="<?php echo s($taskOpenUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" class="block w-full text-left">
                                        <p class="text-xs font-semibold text-primary truncate hover:underline"><?php echo s((string) ($task['title'] ?? 'Tarea')); ?></p>
                                        <span class="<?php echo ui_badge_classes($taskDueTone, 'dot', 'xs'); ?>"><?php echo s((string) ($task['due_at'] ?? 'Sin fecha')); ?></span>
                                        <span class="label-mono text-[9px] text-secondary"> · <?php echo s((string) ($task['priority'] ?? 'media')); ?></span>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'list_recent_tickets'): ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Tickets recientes</p>
                        <button hx-get="router.php?view=tickets" hx-target="#main-content" class="nxg-widget__footlink" style="margin-block-start:0">Ver todos</button>
                    </div>
                    <?php $recentTickets = $dashboardRecentTickets; ?>
                    <?php if (empty($recentTickets)): ?>
                        <?php
                        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'No hay tickets recientes.', 'class' => 'core-state--compact'];
                        include __DIR__ . '/partials/core_state.php';
                        unset($coreState);
                        ?>
                    <?php else: ?>
                        <ul class="space-y-2">
                            <?php foreach ($recentTickets as $ticket): ?>
                                <?php $ticketOpenUrl = 'router.php?view=tickets_view&id=' . (int) ($ticket['id'] ?? 0); ?>
                                <?php
                                $ticketStatus = strtolower(trim((string) ($ticket['status'] ?? 'open')));
                                $ticketStatusLabel = [
                                    'open' => 'Nuevo',
                                    'answered_customer' => 'Pendiente staff',
                                    'answered_staff' => 'Respondido',
                                    'closed' => 'Cerrado',
                                ][$ticketStatus] ?? 'Cerrado';
                                $ticketPriority = strtolower(trim((string) ($ticket['priority'] ?? 'normal')));
                                $ticketPriorityLabel = [
                                    'low' => 'Baja',
                                    'normal' => 'Normal',
                                    'high' => 'Alta',
                                    'urgent' => 'Urgente',
                                ][$ticketPriority] ?? 'Normal';
                                $ticketRowPriorityTone = ui_badge_state_tone('ticket_priority', $ticketPriority);
                                $ticketStatusTone = ui_badge_state_tone('ticket', $ticketStatus);
                                $ticketRowTone = in_array($ticketRowPriorityTone, ['danger', 'warning'], true)
                                    ? $ticketRowPriorityTone
                                    : $ticketStatusTone;
                                ?>
                                <li data-dashboard-context-row data-ds-accent="<?php echo s($ticketRowTone); ?>" class="border border-secondary/10 rounded-md px-3 py-2">
                                    <button type="button" hx-get="<?php echo s($ticketOpenUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" class="block w-full text-left">
                                        <p class="text-xs font-semibold text-primary truncate hover:underline"><?php echo s((string) ($ticket['title'] ?? 'Ticket')); ?></p>
                                        <span class="mt-1 flex flex-wrap items-center gap-1.5">
                                            <span class="<?php echo ui_badge_state_classes('ticket', $ticketStatus, 'dot', 'xs'); ?>"><?php echo s($ticketStatusLabel); ?></span>
                                            <span class="<?php echo ui_badge_state_classes('ticket_priority', $ticketPriority, 'dot', 'xs'); ?>">Prioridad <?php echo s($ticketPriorityLabel); ?></span>
                                            <span class="label-mono text-[9px] text-secondary"><?php echo s((string) ($ticket['updated_at'] ?? 'Sin fecha')); ?></span>
                                        </span>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'list_upcoming_tasks'): ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Próximas tareas</p>
                        <button hx-get="router.php?view=tareas&modo=lista" hx-target="#main-content" class="nxg-widget__footlink" style="margin-block-start:0">Ver todas</button>
                    </div>
                    <?php $upcomingTasks = is_array($stats['upcoming_tasks'] ?? null) ? $stats['upcoming_tasks'] : []; ?>
                    <?php if (empty($upcomingTasks)): ?>
                        <?php
                        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'No hay tareas próximas.', 'class' => 'core-state--compact'];
                        include __DIR__ . '/partials/core_state.php';
                        unset($coreState);
                        ?>
                    <?php else: ?>
                        <ul class="space-y-2">
                            <?php foreach ($upcomingTasks as $task): ?>
                                <?php $taskOpenUrl = 'router.php?view=tareas&modo=lista&reset_view=1&task_id=' . (int) ($task['id'] ?? 0); ?>
                                <li class="border border-secondary/10 rounded-md px-3 py-2">
                                    <button type="button" hx-get="<?php echo s($taskOpenUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" class="block w-full text-left">
                                        <p class="text-xs font-semibold text-primary truncate hover:underline"><?php echo s((string) ($task['title'] ?? 'Tarea')); ?></p>
                                        <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($task['due_at'] ?? '')); ?> · <?php echo s((string) ($task['priority'] ?? 'media')); ?></p>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'list_recent_leads'): ?>
                    <?php
                    $recentLeads = $dashboardRecentLeads;
                    $recentLeadSources = [];
                    foreach ($recentLeads as $recentLeadSource) {
                        $sourceValue = trim((string) ($recentLeadSource['source'] ?? ''));
                        if ($sourceValue !== '') {
                            $recentLeadSources[$sourceValue] = $sourceValue;
                        }
                    }
                    ?>
                    <div data-dashboard-widget-menu>
                        <div class="nxg-widget__head">
                            <p class="nxg-widget__title">Leads recientes</p>
                            <span class="flex items-center gap-2">
                                <button type="button" data-dashboard-widget-menu-trigger aria-expanded="false" aria-controls="dashboard-recent-leads-filters" class="nxg-widget__footlink" style="margin-block-start:0">Filtrar</button>
                                <button hx-get="router.php?view=prospectos&modo=lista" hx-target="#main-content" class="nxg-widget__footlink" style="margin-block-start:0">Ver todos</button>
                            </span>
                        </div>
                        <div id="dashboard-recent-leads-filters" data-dashboard-widget-menu-panel hidden class="mb-3 grid gap-3 rounded-md border border-secondary/15 bg-neutral/30 p-3 sm:grid-cols-2">
                            <label class="block text-[10px] font-semibold uppercase tracking-wide text-secondary" for="dashboard-recent-leads-period">Periodo
                                <select id="dashboard-recent-leads-period" data-dashboard-widget-menu-field data-dashboard-recent-leads-period class="mt-1 <?php echo ui_field_classes('select', 'sm'); ?>">
                                    <option value="always">Siempre</option>
                                    <option value="7d">Últimos 7 días</option>
                                </select>
                            </label>
                            <label class="block text-[10px] font-semibold uppercase tracking-wide text-secondary" for="dashboard-recent-leads-source">Procedencia
                                <select id="dashboard-recent-leads-source" data-dashboard-widget-menu-field data-dashboard-recent-leads-source class="mt-1 <?php echo ui_field_classes('select', 'sm'); ?>">
                                    <option value="">Todas</option>
                                    <?php foreach ($recentLeadSources as $sourceValue): ?>
                                        <option value="<?php echo s($sourceValue); ?>"><?php echo s($sourceValue); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <div class="sm:col-span-2 flex justify-end">
                                <button type="button" data-dashboard-widget-menu-clear class="nxg-widget__footlink" style="margin-block-start:0">Limpiar filtros</button>
                            </div>
                        </div>
                    </div>
                    <?php if (empty($recentLeads)): ?>
                        <?php
                        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'region' => 'inline', 'message' => 'Sin leads recientes.', 'class' => 'core-state--compact'];
                        include __DIR__ . '/partials/core_state.php';
                        unset($coreState);
                        ?>
                    <?php else: ?>
                        <ul class="space-y-2" data-dashboard-recent-leads-list>
                            <?php foreach ($recentLeads as $lead): ?>
                                <?php $leadDetailUrl = 'router.php?view=prospectos&modo=detalle&id=' . (int) ($lead['id'] ?? 0); ?>
                                <?php $leadRowCreatedAt = strtotime((string) ($lead['created_at_raw'] ?? '')); ?>
                                <?php $leadRowTone = $leadRowCreatedAt !== false && $leadRowCreatedAt >= strtotime('-7 days') ? 'info' : 'neutral'; ?>
                                <li data-dashboard-context-row data-ds-accent="<?php echo s($leadRowTone); ?>" class="border border-secondary/10 rounded-md px-3 py-2" data-dashboard-recent-lead data-dashboard-recent-lead-source="<?php echo s(trim((string) ($lead['source'] ?? ''))); ?>" data-dashboard-recent-lead-created-at="<?php echo s((string) ($lead['created_at_raw'] ?? '')); ?>">
                                    <button type="button" hx-get="<?php echo s($leadDetailUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" class="block w-full text-left">
                                        <span class="flex items-center gap-2">
                                            <?php
                                            $commercialIdentityEntityType = 'prospect';
                                            $commercialIdentityRow = $lead;
                                            $commercialIdentitySize = 40;
                                            $commercialIdentityClass = 'h-8 w-8 shrink-0';
                                            $commercialIdentityAlt = '';
                                            include __DIR__ . '/partials/commercial_identity_avatar.php';
                                            unset($commercialIdentityEntityType, $commercialIdentityRow, $commercialIdentitySize, $commercialIdentityClass, $commercialIdentityAlt);
                                            ?>
                                            <span class="min-w-0"><span class="block text-xs font-semibold text-primary truncate hover:underline"><?php echo s((string) ($lead['name'] ?? 'Lead')); ?></span><span class="block label-mono text-[9px] text-secondary"><?php echo s((string) ($lead['source'] ?? 'Sin origen')); ?> · <?php echo s((string) ($lead['created_at'] ?? '')); ?></span></span>
                                        </span>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="hidden py-3 text-center label-mono text-[9px] text-secondary" data-dashboard-recent-leads-empty>No hay leads para este filtro.</p>
                        <script>
                        (() => {
                            const root = document.querySelector('[data-dashboard-recent-leads="1"]');
                            if (!root || root.dataset.dashboardRecentLeadsReady === '1') return;
                            root.dataset.dashboardRecentLeadsReady = '1';

                            const storageKey = 'crm.dashboard.recent-leads.filters.v1';
                            const period = root.querySelector('[data-dashboard-recent-leads-period]');
                            const source = root.querySelector('[data-dashboard-recent-leads-source]');
                            const rows = root.querySelectorAll('[data-dashboard-recent-lead]');
                            const empty = root.querySelector('[data-dashboard-recent-leads-empty]');
                            if (!period || !source || rows.length === 0 || !empty) return;

                            let saved = {};
                            try { saved = JSON.parse(window.localStorage.getItem(storageKey) || '{}') || {}; } catch (_) {}
                            period.value = saved.period === '7d' ? '7d' : 'always';
                            if ([...source.options].some((option) => option.value === saved.source)) source.value = saved.source;

                            const apply = () => {
                                const sevenDaysAgo = Date.now() - (7 * 24 * 60 * 60 * 1000);
                                let visible = 0;
                                rows.forEach((row) => {
                                    const rowSource = row.dataset.dashboardRecentLeadSource || '';
                                    const rawCreatedAt = row.dataset.dashboardRecentLeadCreatedAt || '';
                                    const createdAt = Date.parse(rawCreatedAt.replace(' ', 'T'));
                                    const inPeriod = period.value !== '7d' || (!Number.isNaN(createdAt) && createdAt >= sevenDaysAgo);
                                    const matchesSource = source.value === '' || rowSource === source.value;
                                    row.hidden = !(inPeriod && matchesSource);
                                    if (!row.hidden) visible += 1;
                                });
                                empty.hidden = visible > 0;
                                try { window.localStorage.setItem(storageKey, JSON.stringify({ period: period.value, source: source.value })); } catch (_) {}
                            };

                            period.addEventListener('change', apply);
                            source.addEventListener('change', apply);
                            apply();
                        })();
                        </script>
                    <?php endif; ?>
                <?php elseif ($widgetId === 'quick_actions'): ?>
                    <div class="nxg-widget__head">
                        <p class="nxg-widget__title">Acciones rápidas</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <button hx-get="router.php?view=clientes&modo=lista&open_create=1" hx-target="#main-content" class="px-3 py-2 border border-secondary/20 rounded-md text-left hover:border-tertiary/40 transition-all">
                            <span class="label-mono text-[9px] text-secondary">Clientes</span>
                            <p class="text-xs font-semibold text-primary">Nuevo cliente</p>
                        </button>
                        <button hx-get="router.php?view=prospectos&modo=formulario" hx-target="#main-content" class="px-3 py-2 border border-secondary/20 rounded-md text-left hover:border-tertiary/40 transition-all">
                            <span class="label-mono text-[9px] text-secondary">Leads</span>
                            <p class="text-xs font-semibold text-primary">Nuevo lead</p>
                        </button>
                        <button hx-get="router.php?view=tareas&modo=formulario" hx-target="#main-content" class="px-3 py-2 border border-secondary/20 rounded-md text-left hover:border-tertiary/40 transition-all">
                            <span class="label-mono text-[9px] text-secondary">Tareas</span>
                            <p class="text-xs font-semibold text-primary">Nueva tarea</p>
                        </button>
                    </div>
                <?php else: ?>
                    <?php
                    $moduleWidgetPath = (string) ($widgetMountPaths[$widgetId] ?? '');
                    if ($moduleWidgetPath !== '' && is_file($moduleWidgetPath)) {
                        $module_mount = $meta['module_mount'] ?? null;
                        $module_mount_point = 'dashboard.widgets';
                        $module_mount_widget_id = $widgetId;
                        $module_mount_target = '#main-content';
                        $module_mount_swap = 'innerHTML';
                        include $moduleWidgetPath;
                    } else {
                        ?>
                        <p class="label-mono text-[9px] text-secondary">Widget no disponible.</p>
                        <?php
                    }
                    ?>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')): ?>
        <section id="dashboard-hook-widgets" class="space-y-4">
            <?php $gestor_modulos->do_hook('dashboard_widgets', $stats, $activeWidgetIds, $widgetCatalog); ?>
        </section>
    <?php endif; ?>
</div>

<script data-fragment-script="dashboard-charts-init-v1">
(() => {
    const root = document.getElementById('main-content');
    if (!root) {
        return;
    }
    if (window.CRMECharts && typeof window.CRMECharts.autoMount === 'function') {
        window.CRMECharts.autoMount(root);
    }
})();
</script>

<script data-fragment-script="dashboard-selection-v1">
(() => {
    const versioned = (path) => {
        const version = String(window.CRM_ASSET_VERSION || '').trim();
        return path + (path.includes('?') ? '&' : '?') + 'v=23' + (version ? '&build=' + encodeURIComponent(version) : '');
    };
    const loadScript = (src, ready) => {
        if (ready()) return Promise.resolve();
        const current = document.querySelector('script[data-dashboard-grid-script="' + src + '"]');
        if (current) return new Promise((resolve, reject) => {
            current.addEventListener('load', resolve, { once: true });
            current.addEventListener('error', reject, { once: true });
        });
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.dataset.dashboardGridScript = src;
            script.onload = resolve;
            script.onerror = () => { script.remove(); reject(new Error('No se pudo cargar el runtime del dashboard.')); };
            document.head.appendChild(script);
        });
    };
    const boot = () => {
        if (!window.CoreDashboardGrid || Number(window.CoreDashboardGrid.version || 0) < 23 || typeof window.CoreDashboardGrid.mountSelection !== 'function') {
            throw new Error('El selector del dashboard no está disponible.');
        }
        return window.CoreDashboardGrid.mountSelection({
            containerId: 'dashboard-layout',
            scope: 'dashboard_main',
            layoutVersion: 4,
            allowReplace: true,
            labels: <?php echo json_encode($widgetLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
            defaultVisibleIds: <?php echo json_encode($activeWidgetIds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
        });
    };
    const runtimeReady = () => Boolean(window.CoreDashboardGrid && Number(window.CoreDashboardGrid.version || 0) >= 23 && typeof window.CoreDashboardGrid.mountSelection === 'function');
    const initializationState = window.__CRMMainDashboardSelectionInitialization || (window.__CRMMainDashboardSelectionInitialization = {
        container: null,
        promise: null,
    });
    const ensureAssets = () => {
        if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
            return window.CRMAssetLoader.load('dashboardGrid')
                .then(() => loadScript(versioned('assets/js/core-dashboard-grid.js'), runtimeReady));
        }
        return loadScript(versioned('assets/js/core-dashboard-grid.js'), runtimeReady);
    };
    const initializeDashboardGrid = () => {
        const container = document.getElementById('dashboard-layout');
        if (!container || container.dataset.coreDashboardGridMounted === '1') {
            return Promise.resolve();
        }
        if (initializationState.container === container && initializationState.promise) {
            return initializationState.promise;
        }
        let attempt = 0;
        const start = () => {
            attempt += 1;
            return ensureAssets().then(() => {
                const current = document.getElementById('dashboard-layout');
                if (!current || current !== container || current.dataset.coreDashboardGridMounted === '1') {
                    return;
                }
                const instance = boot();
                if (!instance || !instance.ready) {
                    throw new Error('El selector no completó el montaje del dashboard.');
                }
                return instance.ready.then((mounted) => {
                    if (!mounted || current.dataset.coreDashboardGridMounted !== '1' || current.dataset.layoutReady !== '1') {
                        throw new Error('El selector no completó el montaje del dashboard.');
                    }
                });
            }).catch((error) => {
                if (attempt < 2 && document.getElementById('dashboard-layout') === container) {
                    return new Promise((resolve) => window.setTimeout(resolve, 80)).then(start);
                }
                throw error;
            });
        };
        initializationState.container = container;
        initializationState.promise = start()
            .catch((error) => {
                console.error('[Dashboard grid]', error);
                const current = document.getElementById('dashboard-layout');
                if (current === container) {
                    current.dataset.coreDashboardGridMounted = '';
                }
            })
            .finally(() => {
                if (initializationState.container === container) {
                    initializationState.promise = null;
                }
            });
        return initializationState.promise;
    };
    window.CRMInitializeDashboardGrid = initializeDashboardGrid;
    initializeDashboardGrid();
})();
</script>
