<?php

declare(strict_types=1);

$view = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/renovaciones.php');
$contact = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/ren_contact.php');
$status = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/ren_status.php');
$cancel = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/ren_cancel.php');
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$failures = [];

foreach ([
    'name="rl" data-core-select data-core-select-engine="native"',
    'name="tp" data-core-select data-core-select-engine="pines" data-core-select-search="true"',
    'name="ag" data-core-select data-core-select-engine="pines" data-core-select-search="true"',
    'name="win" data-core-select data-core-select-engine="native"',
    'name="channel" data-core-select data-core-select-engine="native"',
    'name="reason" data-core-select data-core-select-engine="native"',
    "ui_button_classes('primary', 'sm')",
    "ui_button_classes('danger', 'sm')",
    "'type' => 'radio'",
    "'name' => 'outcome'",
    "'name' => 'cancel_policy'",
    "'value' => 'no_renovado'",
    "'value' => 'cancelado'",
    "'value' => '1'",
    "'checked' => true",
    'core_form_choice.php',
    'id="cs-ren-contact-form"',
    'id="cs-ren-neg-form"',
    'id="cs-ren-cancel-form"',
    "new FormData(e.target)",
] as $contract) {
    if (!str_contains($view, $contract)) $failures[] = 'Renovaciones perdió un contrato UI/HTML: ' . $contract;
}

if (substr_count($view, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'") !== 1
    || str_contains($view, 'cs_kpis(')) {
    $failures[] = 'El grupo de Renovaciones debe componer CoreKpiCard, sin conservar cs_kpis.';
}
foreach ([
    'renovaciones_pendientes', 'renovaciones_urgentes', 'renovaciones_proximas',
    'renovaciones_negociacion', 'renovaciones_mes', 'renovaciones_ratio',
] as $kpiId) {
    if (!str_contains($view, "'id' => '{$kpiId}'")) $failures[] = "Falta la identidad estable {$kpiId}.";
}
if (substr_count($view, "'target' => '#cs-ren-region', 'swap' => 'outerHTML'") !== 5) {
    $failures[] = 'Los cinco drill-downs deben conservar la región HTMX y outerHTML.';
}
if (!str_contains($view, "'hint' => 'renovadas / gestiones cerradas del año'")) {
    $failures[] = 'El ratio debe conservar su denominador/contexto como hint, sin simular tendencia.';
}
if (!str_contains($view, "'tone' => 'danger'") || !str_contains($view, "'tone' => 'warning'")) {
    $failures[] = 'Los vencimientos urgentes y próximos deben distinguirse con tonos semánticos.';
}
if (substr_count($view, "array_unique([...\$remove, 'partial'])") < 1) {
    $failures[] = 'El href fallback debe eliminar partial sin perder el estado de filtro admitido.';
}

preg_match_all('/<select\b[^>]*\bdata-core-select(?=[\s>])/i', $view, $mountedSelects);
preg_match_all('/<select\b/i', $view, $allSelects);
if (count($mountedSelects[0]) !== 6 || count($allSelects[0]) !== 6) {
    $failures[] = 'Los seis selects visibles deben montar CoreSelect exactamente una vez.';
}
if (substr_count($view, "ui_button_classes('primary', 'sm')") !== 2
    || substr_count($view, "ui_button_classes('danger', 'sm')") !== 1) {
    $failures[] = 'Las acciones Registrar/Guardar/Cerrar gestión deben usar sus variantes oficiales.';
}
if (substr_count($view, "include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';") !== 3) {
    $failures[] = 'Outcome y cancel_policy deben componer CoreChoice en sus tres controles.';
}

foreach ([
    [$contact, "\$_POST['channel']", "\$_POST['note']", "\$_POST['next_date']"],
    [$status, "\$_POST['new_premium']", "\$_POST['status']"],
    [$cancel, "\$_POST['outcome']", "\$_POST['reason']", "\$_POST['notes']", "\$_POST['cancel_policy']"],
] as $actionContracts) {
    $action = array_shift($actionContracts);
    foreach ($actionContracts as $contract) {
        if (!str_contains($action, $contract)) $failures[] = 'Una acción perdió un campo del payload: ' . $contract;
    }
}

$viewPermissions = [];
$actions = [];
foreach (($manifest['views'] ?? []) as $entry) {
    if (($entry['id'] ?? '') === 'correduria_renovaciones') $viewPermissions = $entry['permissions'] ?? [];
}
foreach (($manifest['actions'] ?? []) as $entry) {
    if (in_array(($entry['id'] ?? ''), ['ren_contact', 'ren_status', 'ren_cancel'], true)) {
        $actions[$entry['id']] = $entry;
    }
}
if (!in_array('ver', $viewPermissions, true) || !in_array('gestionar', $viewPermissions, true)) {
    $failures[] = 'La vista cambió sus permisos declarados.';
}
foreach (['ren_contact', 'ren_status', 'ren_cancel'] as $actionId) {
    $action = $actions[$actionId] ?? [];
    if (($action['view'] ?? '') !== 'correduria_renovaciones'
        || ($action['permission'] ?? '') !== 'correduria_renovaciones.gestionar'
        || ($action['methods'] ?? []) !== ['POST']) {
        $failures[] = "El manifiesto cambió vista, permiso o método de {$actionId}.";
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Renovaciones compone CoreKpiCard, CoreSelect/CoreChoice y conserva filtros, payloads, acciones y permisos.\n";
