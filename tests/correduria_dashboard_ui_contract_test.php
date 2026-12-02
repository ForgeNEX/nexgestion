<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string)file_get_contents($root . '/modules/correduria_seguros/views/dashboard.php');
$liveAction = (string)file_get_contents($root . '/modules/correduria_seguros/actions/dashboard_data.php');
$manifest = json_decode((string)file_get_contents($root . '/modules/correduria_seguros/manifest.json'), true);
$failures = [];

$metricIds = ['clientes', 'polizas', 'prima', 'comisiones', 'siniestros', 'renovaciones'];
if (preg_match_all("/\\['id' => '(?:clientes|polizas|prima|comisiones|siniestros|renovaciones)'/", $view) !== count($metricIds)) {
    $failures[] = 'El dashboard debe conservar exactamente sus seis métricas declaradas.';
}
foreach ($metricIds as $metricId) {
    if (!str_contains($view, "'id' => '{$metricId}'")) {
        $failures[] = "Falta la identidad CoreKpiCard estable para {$metricId}.";
    }
    if (!str_contains($liveAction, "'{$metricId}'")) {
        $failures[] = "La acción dashboard_data dejó de devolver {$metricId}.";
    }
}

foreach ([
    "include __DIR__ . '/../../../views/partials/core_kpi_card.php'",
    "'target' => '#main-content'",
    "'swap' => 'innerHTML'",
    "'pushUrl' => 'true'",
    "href' => cs_url('comisiones', ['st' => 'pendiente'])",
    "'tone' => 'warning'",
    "fetch('router.php?view=correduria_dashboard&action=dashboard_data'",
    "document.querySelector('[data-core-kpi-card-id=\"' + k + '\"] [data-core-kpi-card-region=\"value\"]')",
    'setInterval(refresh, 60000)',
    'cs_report_build($pdo, \'evolucion_cartera\'',
    'cs_report_build($pdo, \'produccion_ramo\'',
    'data-crm-chart="echarts"',
    'action="router.php?view=correduria_dashboard&action=dashboard_pdf"',
    "ui_button_classes('secondary', 'sm')",
    'data-ds-accent="warning" data-ds-accent-role="value"',
    'data-ds-accent="<?php echo $overdue ? \'danger\' : \'neutral\'; ?>" data-ds-accent-role="text"',
] as $contract) {
    if (!str_contains($view, $contract)) {
        $failures[] = 'El dashboard perdió un contrato de KPI, refresco, informe o gráfica: ' . $contract;
    }
}

if (str_contains($view, 'cs_kpis(') || str_contains($view, 'data-dash-kpi=') || str_contains($view, "'color' =>")) {
    $failures[] = 'El dashboard conserva su tarjeta KPI local en vez de CoreKpiCard.';
}
if (preg_match('/(?:bg|text|border|divide|ring|hover:text|hover:bg)-(?:slate|gray|indigo|blue|sky|emerald|green|amber|orange|red|rose|yellow|purple)-/', $view)) {
    $failures[] = 'El dashboard reintrodujo una paleta física en vez de tokens Theme V2.';
}

$dashboardView = [];
$dashboardData = [];
foreach (($manifest['views'] ?? []) as $entry) {
    if (($entry['id'] ?? '') === 'correduria_dashboard') $dashboardView = $entry;
}
foreach (($manifest['actions'] ?? []) as $entry) {
    if (($entry['id'] ?? '') === 'dashboard_data') $dashboardData = $entry;
}
if (!in_array('ver', $dashboardView['permissions'] ?? [], true)) {
    $failures[] = 'El manifiesto cambió el permiso de lectura del dashboard.';
}
if (($dashboardData['view'] ?? '') !== 'correduria_dashboard'
    || ($dashboardData['permission'] ?? '') !== 'correduria_dashboard.ver'
    || ($dashboardData['methods'] ?? []) !== ['GET']) {
    $failures[] = 'dashboard_data cambió de vista, permiso o método.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Dashboard usa CoreKpiCard y conserva métricas, HTMX, auto-refresh, charts, PDF y permisos.\n";
