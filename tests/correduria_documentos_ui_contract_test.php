<?php

declare(strict_types=1);

$root = __DIR__ . '/../modules/correduria_seguros';
$view = (string) file_get_contents($root . '/views/documentos.php');
$actions = [];
foreach (['doc_upload', 'doc_new_version', 'doc_update', 'doc_bulk'] as $name) {
    $actions[$name] = (string) file_get_contents($root . '/actions/' . $name . '.php');
}
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$kpiStart = strpos($view, '$coreKpis = [');
$kpiEnd = strpos($view, '<?php echo cs_chips($chips', $kpiStart === false ? 0 : $kpiStart);
$kpiBlock = $kpiStart !== false && $kpiEnd !== false ? substr($view, $kpiStart, $kpiEnd - $kpiStart) : '';
$kpiIds = [
    'documentos_total', 'documentos_caducan_30_dias', 'documentos_caducados',
    'documentos_visibles_portal', 'documentos_subidos_mes',
];
foreach ($kpiIds as $id) {
    $expect(str_contains($kpiBlock, "'id' => '{$id}'"), "La métrica {$id} conserva identidad CoreKpiCard.");
}
$expect(substr_count($kpiBlock, "'target' => '#cs-doc-region'") === 5, 'Los cinco KPI conservan su target HTMX.');
$expect(substr_count($kpiBlock, "'swap' => 'outerHTML'") === 5, 'Los cinco KPI conservan outerHTML.');
$expect(str_contains($kpiBlock, "'tone' => 'warning'") && str_contains($kpiBlock, "'tone' => 'danger'"), 'Caducidad próxima/vencida expresa tonos semánticos warning/danger.');
$expect(str_contains($view, "array_unique([...\$remove, 'partial'])") && str_contains($view, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'"), 'Los KPI usan CoreKpiCard y mantienen fallback HTML sin partial=table.');
$expect(!str_contains($view, 'cs_kpis('), 'Documentos no mantiene el wrapper KPI local.');

$expect(substr_count($view, 'data-core-filepond-store-as-file="true"') === 2, 'Las dos entradas de archivo deben usar CoreFilePond con storeAsFile.');
$expect(substr_count($view, 'data-core-filepond-max-file-size="20MB"') === 2, 'Las dos entradas conservan el máximo de 20 MB.');
$expect(substr_count($view, 'data-core-filepond-accepted-file-types=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt"') === 2, 'Las dos entradas conservan los formatos admitidos.');
$expect(substr_count($view, 'data-core-select') >= 14, 'Filtros, acciones masivas, tipo documental y seis vínculos declaran CoreSelect.');
$expect(substr_count($view, "ui_field_classes('select', 'sm')") >= 1, 'Los selects de vínculo usan la primitiva visual del core.');
$expect(str_contains($view, 'hx-target="#cs-doc-region" hx-swap="outerHTML"'), 'El filtro conserva su destino y swap HTMX.');
$expect(str_contains($view, 'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"'), 'El filtro conserva su contrato de disparo.');
$expect(str_contains($view, "window.addEventListener('core:filepond:addfile'"), 'El autollenado del título usa el evento oficial de FilePond.');
$expect(!str_contains($view, 'data-cs-dropzone') && !str_contains($view, "document.addEventListener('drop'"), 'No queda una capa drag-and-drop paralela a CoreFilePond.');
$expect(str_contains($view, 'window.CoreFilePond.remount(form)'), 'El reset de subida remonta CoreFilePond tras form.reset().');
$expect(substr_count($view, "ui_button_classes('primary', 'sm')") === 3, 'Subir, subir versión y guardar metadatos usan botones primarios del core.');
$expect(!preg_match('/<button type="submit" class="(?:inline-flex items-center gap-1\.5 px-4 py-1\.5 rounded-lg bg-(?:slate-900|emerald-600) text-white)[^"]*"/', $view), 'Los submits no reintroducen piel visual manual fuera de ui_button_classes().');
$expect(str_contains($view, "setFormValue(f, 'client_id', d.client_id || 0)"), 'La edición hidrata vínculos mediante el contrato CoreSelect.');
$expect(str_contains($view, "window.setTimeout(function () {\n      setFormValue(f, 'document_type'"), 'Los selects editados se hidratan tras el reset asíncrono de CoreSelect.');
$expect(str_contains($view, '<input type="hidden" name="is_client_visible" value="0">') && str_contains($view, '<input type="checkbox" name="is_client_visible" value="1"'), 'La visibilidad conserva el par hidden/checkbox y su orden de envío.');

foreach ([
    'doc_upload' => ["cs_require('subir')", "'file'", "'title'", "'document_type'", "'client_id'", "'policy_id'", "'siniestro_id'", "'expiry_date'", "'is_client_visible'"],
    'doc_new_version' => ["cs_require('subir')", "'file'", "'id'"],
    'doc_update' => ["cs_require('editar')", "'id'", "'document_type'", "'client_id'", "'policy_id'", "'siniestro_id'", "'is_client_visible'"],
    'doc_bulk' => ["cs_require('editar')", "'op'", "'ids'"],
] as $action => $contracts) {
    foreach ($contracts as $contract) {
        $expect(str_contains($actions[$action], $contract), "{$action} conserva el contrato {$contract}.");
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Documento conserva contratos de filtros, acciones, archivos y primitivas oficiales.\n";
