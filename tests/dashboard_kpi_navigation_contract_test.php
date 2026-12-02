<?php
declare(strict_types=1);

function dashboard_kpi_navigation_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$read = static fn(string $path): string => (string) file_get_contents($root . '/' . $path);

$dashboard = $read('views/dashboard.php');
$coreKpiCard = $read('views/partials/core_kpi_card.php');
$prospects = $read('views/prospectos.php');
$clients = $read('views/clientes.php');
$clientsList = $read('views/partials/clientes/lista.php');
$tickets = $read('views/tickets.php');
$expenses = $read('views/partials/gestion_gastos.php');
$billing = $read('views/partials/gestion_facturacion.php');
$gestion = $read('views/gestion.php');
$propuestas = $read('views/propuestas_presupuestos.php');

dashboard_kpi_navigation_assert(str_contains($dashboard, 'f_converted_from=') && str_contains($dashboard, 'f_created_from='), 'El dashboard principal debe conservar filtros temporales en conversiones y nuevos leads.');
dashboard_kpi_navigation_assert(str_contains($dashboard, 'kpi_conversion_rate_total') && str_contains($dashboard, 'kpi_conversion_rate_30d') && str_contains($dashboard, "'target' => '#main-content'") && str_contains($coreKpiCard, "'hx-target'"), 'Las tasas de conversión del dashboard principal deben ser navegables mediante CoreKpiCard.');
dashboard_kpi_navigation_assert(str_contains($prospects, "'active'") && str_contains($prospects, "p.status IN ('nuevo', 'contactado', 'calificado')"), 'Prospectos debe resolver el KPI Activos con un filtro compuesto real.');
dashboard_kpi_navigation_assert(str_contains($prospects, ':status_active') && substr_count($prospects, ':status_value') === 2, 'El filtro compuesto de Prospectos debe evitar placeholders PDO repetidos en la misma consulta.');
// MD4-200: los bloques del mini dashboard sustituyen a los KPI del panel, pero
// su destino sigue siendo la misma lista filtrada. Además conservan el contexto
// de filtros activo y sólo sobrescriben su propio filtro, porque ahora la fila
// vive encima de una lista que ya puede estar filtrada.
dashboard_kpi_navigation_assert(str_contains($prospects, "'f_created_from' => \$prospectsMiniSevenDaysFrom") && str_contains($prospects, "'f_created_from' => \$prospectsMiniThirtyDaysFrom") && str_contains($prospects, "'f_status' => 'active'") && str_contains($prospects, "'f_status' => 'convertido'"), 'Los bloques de Prospectos deben abrir la lista filtrada por su propio criterio.');
dashboard_kpi_navigation_assert(str_contains($prospects, '$prospectsMiniContext = array_merge([\'view\' => \'prospectos\', \'modo\' => \'lista\'], $list_context_params);') && str_contains($prospects, 'array_merge($prospectsMiniContext, $ownFilter)'), 'Cada bloque de Prospectos debe preservar el contexto de filtros y sobrescribir sólo el suyo.');
dashboard_kpi_navigation_assert(str_contains($clients, 'has_phone') && str_contains($clients, 'has_email') && str_contains($clients, 'has_province') && str_contains($clients, 'created_from'), 'La lista de Clientes debe aceptar los filtros que necesitan sus KPI.');
dashboard_kpi_navigation_assert(str_contains($clients, "['has_phone' => '1']") && str_contains($clients, "['has_email' => '1']") && str_contains($clients, "['has_province' => '1']") && str_contains($clients, "['created_from' => \$clientsMiniSevenDaysFrom]"), 'Los bloques de Clientes deben apuntar a sus filtros semánticos.');
dashboard_kpi_navigation_assert(str_contains($clients, 'array_merge($clientsMiniContext, $ownFilter)') && str_contains($clients, "\$clientsMiniContext['tag_id'] = (string) \$tag_filter_id;") && str_contains($clients, "\$clientsMiniContext['insight'] = \$insight_filter;"), 'Cada bloque de Clientes debe preservar el contexto de filtros y sobrescribir sólo el suyo.');
dashboard_kpi_navigation_assert(str_contains($clientsList, "include __DIR__ . '/../core_mini_dashboard.php'") && str_contains($clientsList, "'catalog' => \$clientsMiniCatalog"), 'La lista de Clientes debe componer el mini dashboard con el catálogo del dominio.');
foreach (['status_filter=open', 'status_filter=answered_customer', 'status_filter=answered_staff', 'status_filter=closed'] as $ticketFilter) {
    dashboard_kpi_navigation_assert(str_contains($tickets, $ticketFilter), 'Falta navegación KPI de Tickets para ' . $ticketFilter . '.');
}
// MD4-400: Gastos, Facturación y Gestión comercial repiten el modelo del mini
// dashboard: cada bloque construye su destino con `array_merge($context,
// $ownFilter)` + `http_build_query()` en vez de interpolar la query string en
// el href, así que el filtro real ahora se lee como clave de array, no como
// fragmento de URL literal.
dashboard_kpi_navigation_assert(str_contains($expenses, "'expense_from' => date('Y-m-01')") && str_contains($expenses, "'expense_linked' => '1'") && str_contains($expenses, 'gastosAggregateStmt'), 'Gastos debe filtrar el destino y calcular sus totales sobre todo el conjunto.');
dashboard_kpi_navigation_assert(str_contains($billing, "'billing_status' => 'draft'") && str_contains($billing, "'billing_fiscal' => 'submitted'") && str_contains($billing, 'billingListStatusFilter'), 'Facturación debe conservar el filtro del KPI al abrir la lista.');
// La vista operativa de Gestión comercial es `views/propuestas_presupuestos.php`
// (no `views/gestion.php`, que ahora sólo alias-incluye la primera): el total
// y el destino navegable viven ahí.
dashboard_kpi_navigation_assert(str_contains($propuestas, '$proposalCount = array_sum($proposalStatusCountMap)') && str_contains($propuestas, "['view' => 'propuestas_presupuestos']"), 'Gestión debe navegar a documentos y mostrar totales completos.');
dashboard_kpi_navigation_assert(str_contains($gestion, "include __DIR__ . '/propuestas_presupuestos.php';"), 'Gestión debe delegar `section=resumen` en la vista operativa real sin perder parámetros.');

echo "OK dashboard KPI navigation contract\n";
