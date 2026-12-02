<?php

declare(strict_types=1);

$view = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/portal_gestion.php');
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$failures = [];

foreach ([
    "ui_field_classes('text', 'sm', 'auto', 'mono')",
    "ui_field_classes('text', 'sm', 'block', 'mono')",
    'id="cs-por-url" type="text" readonly',
    'type="text" readonly value="<?php echo s((string)$flash[\'activation_url\']); ?>"',
    'id="cs-por-link-modal" data-core-pines-modal-root="1" hidden aria-hidden="true"',
    'role="dialog" aria-modal="true" aria-labelledby="cs-por-link-title"',
    'data-cs-link-value onclick="this.select()"',
    "ui_field_classes('text', 'sm', 'block', 'mono')",
    "modal.querySelector('[data-cs-link-title]').textContent = title;",
    'linkValue.value = url;',
    'linkOpen.href = url;',
    "window.CorePines.openModal(modal, { initialFocus: '[data-cs-link-value]' });",
    'data-core-pines-modal-close="1"',
    'window.CorePines.copyText({',
    'onclick="this.select()"',
    'name="q"',
    'name="st" data-core-select data-core-select-engine="native"',
    'hx-target="#cs-por-region" hx-swap="outerHTML"',
    'action=por_invite',
    'action=por_reset',
    'action=por_toggle',
    'rel="noopener noreferrer"',
    'data-ds-tone="info"',
    'data-ds-tone="success"',
] as $contract) {
    if (!str_contains($view, $contract)) $failures[] = 'La vista perdió o alteró el contrato: ' . $contract;
}

if (substr_count($view, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'") !== 1
    || str_contains($view, 'cs_kpis(')) {
    $failures[] = 'Portal Gestión debe componer CoreKpiCard y dejar de usar cs_kpis.';
}
foreach ([
    'portal_accesos_activos', 'portal_invitaciones_pendientes',
    'portal_logins_30_dias', 'portal_adopcion',
] as $kpiId) {
    if (!str_contains($view, "'id' => '{$kpiId}'")) $failures[] = "Falta la identidad estable {$kpiId}.";
}
if (substr_count($view, "'target' => '#cs-por-region', 'swap' => 'outerHTML'") !== 2) {
    $failures[] = 'Los dos KPI filtrables deben conservar la región HTMX y outerHTML.';
}
if (!str_contains($view, "'hint' => \$kActivos . ' de ' . \$kElegibles . ' clientes con email'")) {
    $failures[] = 'La adopción debe conservar numerador/denominador como hint informativo.';
}
if (substr_count($view, "array_unique([...\$remove, 'partial'])") < 1) {
    $failures[] = 'El href fallback debe eliminar partial y conservar la pestaña/query completa.';
}

if (substr_count($view, "ui_field_classes('text', 'sm', 'auto', 'mono')") !== 2) {
    $failures[] = 'El helper de campos inline debe centralizarse una vez para las dos URL readonly.';
}
if (substr_count($view, "ui_field_classes('text', 'sm', 'block', 'mono')") !== 1) {
    $failures[] = 'El campo readonly del modal debe usar la variante monoespaciada oficial.';
}

if (str_contains($view, 'ov.innerHTML') || str_contains($view, 'cs-por-link-overlay')) {
    $failures[] = 'El enlace/token del portal no debe insertarse como HTML dinámico ni crear un overlay local.';
}
if (preg_match('/(?:bg|text|border|divide|ring|hover:text|hover:bg)-(?:slate|gray|indigo|blue|sky|emerald|green|amber|orange|red|rose|yellow|purple)-/', $view)) {
    $failures[] = 'Portal Gestión reintrodujo una clase de paleta física en vez de tokens Theme V2.';
}

$viewPermissions = [];
$actions = [];
foreach (($manifest['views'] ?? []) as $entry) {
    if (($entry['id'] ?? '') === 'correduria_portal_gestion') $viewPermissions = $entry['permissions'] ?? [];
}
foreach (($manifest['actions'] ?? []) as $entry) {
    if (in_array(($entry['id'] ?? ''), ['por_invite', 'por_reset', 'por_toggle'], true)) {
        $actions[$entry['id']] = $entry;
    }
}

if (!in_array('ver', $viewPermissions, true) || !in_array('gestionar', $viewPermissions, true)) {
    $failures[] = 'La vista cambió sus permisos declarados.';
}
foreach (['por_invite', 'por_reset', 'por_toggle'] as $actionId) {
    $action = $actions[$actionId] ?? [];
    if (($action['view'] ?? '') !== 'correduria_portal_gestion'
        || ($action['permission'] ?? '') !== 'correduria_portal_gestion.gestionar'
        || ($action['methods'] ?? []) !== ['POST']) {
        $failures[] = "La acción {$actionId} cambió de vista, permiso o método.";
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Portal Gestión compone CoreKpiCard, mantiene campos Core UI y conserva selección/copias, filtros HTMX, acciones y permisos.\n";
