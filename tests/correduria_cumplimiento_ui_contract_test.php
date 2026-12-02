<?php

declare(strict_types=1);

$module = __DIR__ . '/../modules/correduria_seguros';
$view = (string) file_get_contents($module . '/views/cumplimiento.php');
$save = (string) file_get_contents($module . '/actions/cum_save.php');
$sign = (string) file_get_contents($module . '/actions/cum_sign.php');
$bulk = (string) file_get_contents($module . '/actions/cum_gdpr_bulk.php');
$settings = (string) file_get_contents($module . '/actions/settings_save.php');
$helpers = (string) file_get_contents($module . '/includes/helpers.php');
$complianceUi = (string) file_get_contents($module . '/includes/mod_cumplimiento.php');
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$expect(str_contains($complianceUi, "ui_badge_classes('neutral', 'soft', 'sm')"), 'El chip de tipo documental usa la primitive neutral/soft/sm.');
$expect(str_contains($complianceUi, 'cs_compliance_types()[$type]') && str_contains($complianceUi, 'cs_cum_type_icon($type)'), 'El chip conserva catálogo e icono por tipo documental.');
$expect(str_contains($view, 'cs_cum_type_chip($d[\'doc_type\'])'), 'La tabla de cumplimiento sigue usando el chip de tipo oficializado.');

foreach ([
    'bg-slate-50', 'border-slate-', 'text-slate-', 'text-indigo-', 'hover:text-indigo-',
    'hover:bg-indigo-', 'divide-slate-', 'bg-white rounded-xl',
] as $legacySkin) {
    $expect(!str_contains($view, $legacySkin), "La piel genérica debe consumir Theme V2, no {$legacySkin}.");
}
$expect(str_contains($view, 'bg-neutral/40 border-b border-secondary/10'), 'Las cabeceras de tabla usan tokens neutrales y de borde Theme V2.');
$expect(str_contains($view, 'hover:bg-tertiary/10') && str_contains($view, 'text-tertiary'), 'Los accesos y enlaces usan el acento configurado del tema.');
$expect(str_contains($view, 'bg-slate-900 text-white') && str_contains($view, 'bg-slate-900/50'), 'Se conserva el contraste invertido de la barra seleccionada y del backdrop de modales propios.');
$expect(str_contains($view, 'text-orange-600') && str_contains($view, 'text-emerald-600'), 'Las señales de advertencia y éxito mantienen sus tonos semánticos.');

foreach ([
    'data-cs-check-all class="<?= htmlspecialchars(ui_field_classes(\'choice\')' => 1,
    'cs-row-check <?= htmlspecialchars(ui_field_classes(\'choice\')' => 1,
    "name=\"cli\" data-core-select data-core-select-search=\"true\"" => 1,
    "name=\"settings[dgsfp_registration]\"" => 1,
    "name=\"settings[dgsfp_rc_policy]\"" => 1,
    "name=\"settings[dgsfp_financial_capacity]\"" => 1,
    "name=\"signed_date\" required value=\"<?php echo date('Y-m-d'); ?>\" class=\"<?= htmlspecialchars(ui_field_classes('text', 'sm')" => 1,
    "name=\"date\" required value=\"<?php echo date('Y-m-d'); ?>\" class=\"<?= htmlspecialchars(ui_field_classes('text', 'sm')" => 1,
] as $contract => $minimum) {
    $expect(substr_count($view, $contract) >= $minimum, "La vista no cumple el patrón UI requerido: {$contract}");
}

$expect(substr_count($view, 'data-core-select-search="true" data-core-select-placeholder="Buscar póliza"') === 1, 'El select generado de pólizas debe montar CoreSelect buscable.');
$expect(substr_count($view, 'data-core-select-search="true" data-core-select-placeholder="Buscar asegurado"') >= 2, 'Los selects generados y el filtro de asegurado deben montar CoreSelect buscable.');
$expect(substr_count($view, "s(ui_field_classes('select', 'sm'))") === 2, 'Los dos selects generados deben usar la primitive de select/sm.');
$selectTags = [];
preg_match_all('/<select\\b[^>]*>/s', $view, $selectTags);
foreach ($selectTags[0] as $tag) {
    $expect(str_contains($tag, 'data-core-select'), "Select sin mount CoreSelect: {$tag}");
}
$expect(substr_count($view, "ui_button_classes('primary', 'sm')") >= 5, 'Los cinco submits de la superficie deben consumir la primitive de botón.');
$expect(str_contains($view, "s(ui_button_classes('secondary', 'sm'))") && str_contains($view, "ui_button_classes('danger', 'sm')"), 'La cabecera y la acción bulk destructiva deben elegir variantes correctas.');
$expect(substr_count($view, "ui_button_classes('ghost', 'sm', true)") >= 7, 'Las acciones icon-only de tabla deben usar ghost/sm/iconOnly.');
$expect(!str_contains($view, 'p-1.5 rounded-md text-secondary hover:text-blue-600'), 'No quedan pieles manuales en acciones icon-only RGPD.');
$expect(substr_count($view, 'data-core-filepond-store-as-file="true"') === 1, 'El adjunto opcional debe usar CoreFilePond storeAsFile.');
$expect(substr_count($view, 'data-core-filepond-max-file-size="20MB"') === 1, 'El control visible conserva el máximo de 20 MB del servidor.');
$expect(str_contains($view, 'data-core-filepond-accepted-file-types=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt"'), 'CoreFilePond debe conservar el allowlist del action.');
$expect(str_contains($view, 'aria-describedby="cs-cum-file-help"'), 'La ayuda de formatos/tamaño debe quedar asociada al upload.');
$expect(!str_contains($view, 'data-cs-dropzone') && !str_contains($view, "document.addEventListener('drop'"), 'No debe coexistir la dropzone propia con CoreFilePond.');
$expect(!str_contains($view, 'csCumFileChosen'), 'El nombre del fichero lo presenta CoreFilePond, sin callback paralelo.');
$expect(str_contains($view, 'window.CoreFilePond.remount(form)'), 'El reset del modal debe reinicializar CoreFilePond.');
$expect(str_contains($view, 'window.CoreSelect.setValue(field, field.value)'), 'La edición debe sincronizar los selects fuente y PineUI.');
$expect(str_contains($view, "setCumFormValue(f, 'policy_id', d.policy_id || 0)"), 'La hidratación de selects debe quedar tras el reset asíncrono.');
$expect(str_contains($view, 'hx-target="#cs-cum-region" hx-swap="outerHTML"'), 'El listado documental conserva el target/swap HTMX.');
$expect(str_contains($view, 'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"'), 'El filtro documental conserva su trigger HTMX.');
$expect(substr_count($view, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'") === 2, 'Los dos grupos de KPI componen CoreKpiCard de forma independiente.');
$expect(!str_contains($view, 'cs_kpis('), 'Cumplimiento no conserva el helper KPI legado.');
foreach ([
    'cumplimiento_pendientes', 'cumplimiento_entregados', 'cumplimiento_firmados',
    'cumplimiento_caducados', 'cumplimiento_rgpd_cobertura',
    'rgpd_asegurados_activos', 'rgpd_consentimiento', 'rgpd_sin_consentimiento', 'rgpd_cobertura',
] as $id) {
    $expect(str_contains($view, "'id' => '{$id}'"), "CoreKpiCard debe conservar una identidad estable para {$id}.");
}
$expect(str_contains($view, "'hint' => \$rgpdCon . ' de ' . \$rgpdTot . ' asegurados activos'"), 'El resumen de consentimiento conserva el contexto de cartera como hint.');
$expect(str_contains($view, "'hint' => 'Objetivo: 100 % de la cartera activa'"), 'La tarjeta de cobertura conserva el objetivo como hint informativo.');
$expect(substr_count($view, "'target' => '#cs-cum-region', 'swap' => 'outerHTML'") === 4, 'Los cuatro drill-downs documentales conservan target y swap.');
$expect(substr_count($view, "'target' => '#cs-rgpd-region', 'swap' => 'outerHTML'") === 3, 'Los tres drill-downs RGPD conservan target y swap.');
$expect(str_contains($view, "array_unique([...\$remove, 'partial'])"), 'Los href fallback eliminan partial sin perder filtros/pestaña del grupo.');

foreach (["'file'", "'doc_type'", "'client_id'", "'policy_id'", "'expiry_date'", "'notes'", 'cs_file_store(\'cumplimiento\', $newId, $type, \'file\')'] as $contract) {
    $expect(str_contains($save, $contract), "cum_save debe conservar el payload/upload {$contract}.");
}
$expect(str_contains($helpers, '$f[\'size\'] > 20 * 1024 * 1024'), 'La validación del servidor sigue fijando el tamaño en 20 MB.');
$expect(str_contains($helpers, "['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx', 'csv', 'txt']"), 'El allowlist del servidor coincide con el control visible.');
foreach (["'signed_date'", "'signer'", "status = 'firmado'"] as $contract) {
    $expect(str_contains($sign, $contract), "cum_sign conserva el contrato {$contract}.");
}
foreach (["'op'", "'grant'", "'revoke'", "'date'", "'ids'"] as $contract) {
    $expect(str_contains($bulk, $contract), "cum_gdpr_bulk conserva el payload {$contract}.");
}
$expect(str_contains($settings, '$_POST[\'settings\']'), 'settings_save conserva el envelope settings[clave].');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Cumplimiento consume las primitivas oficiales y conserva acciones, payloads y HTMX.\n";
