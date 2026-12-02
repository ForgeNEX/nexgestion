<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string)file_get_contents($root . '/modules/correduria_seguros/views/cotizaciones.php');
$filters = (string)file_get_contents($root . '/modules/correduria_seguros/includes/mod_cotizaciones.php');
$export = (string)file_get_contents($root . '/modules/correduria_seguros/actions/cot_export.php');
$datepicker = (string)file_get_contents($root . '/assets/js/core-datepicker.js');
$manifest = json_decode((string)file_get_contents($root . '/modules/correduria_seguros/manifest.json'), true);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$kpiStart = strpos($view, '$coreKpis = [');
$kpiEnd = strpos($view, '<?php echo cs_chips($chips', $kpiStart === false ? 0 : $kpiStart);
$kpiBlock = $kpiStart !== false && $kpiEnd !== false ? substr($view, $kpiStart, $kpiEnd - $kpiStart) : '';
$kpiContracts = [
    'cotizaciones_activas' => ["'label' => 'Cotizaciones activas'", "(string)\$kActivas", "'tone' => 'neutral'", "'st' => 'borrador'"],
    'cotizaciones_enviadas_pendientes' => ["'label' => 'Enviadas pendientes'", "(string)\$kEnviadas", "'tone' => 'neutral'", "'st' => 'enviada'"],
    'cotizaciones_aceptadas_mes' => ["'label' => 'Aceptadas este mes'", "(string)\$kAceptMes", "'tone' => 'success'", "'st' => 'aceptada'"],
    'cotizaciones_tasa_conversion' => ["'label' => 'Tasa de conversión'", "\$kTasa . ' %'", "'tone' => 'neutral'", "\$kAcept . ' aceptadas de ' . \$kCerradas . ' cerradas'"],
];
foreach ($kpiContracts as $id => $fields) {
    $assert(str_contains($kpiBlock, "'id' => '{$id}'"), "{$id} conserva ID CoreKpiCard estable.");
    foreach ($fields as $field) {
        $assert(str_contains($kpiBlock, $field), "{$id} conserva dato, tono y filtro: {$field}");
    }
}
$assert(substr_count($kpiBlock, "'target' => '#cs-cot-region'") === 3, 'Los tres KPI filtrables conservan target HTMX.');
$assert(substr_count($kpiBlock, "'swap' => 'outerHTML'") === 3, 'Los tres KPI filtrables conservan outerHTML.');
$assert(substr_count($kpiBlock, "'href' => \$fallbackUrlFn(") === 3, 'Los tres KPI enlazados conservan fallback de página completa.');
$assert(str_contains($view, "array_unique([...\$remove, 'partial'])") && str_contains($view, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'"), 'La vista usa CoreKpiCard y omite partial=table en fallback.');
$assert(!str_contains($view, 'cs_kpis('), 'Cotizaciones no conserva tarjetas locales.');

$conversionStart = strpos($kpiBlock, "'id' => 'cotizaciones_tasa_conversion'");
$conversion = $conversionStart === false ? '' : substr($kpiBlock, $conversionStart);
$assert(str_contains($conversion, "'hint' => \$kAcept . ' aceptadas de ' . \$kCerradas . ' cerradas'"), 'La tasa mantiene su contexto de aceptadas frente a cerradas como hint, no como tendencia.');
$assert(!str_contains($conversion, "'href' =>") && !str_contains($conversion, "'hx' =>"), 'La tasa informativa no inventa navegación.');

foreach ([
    'id="cs-cot-created-from" type="date" name="fd"',
    'id="cs-cot-created-through" type="date" name="fh"',
    'data-core-datepicker-placeholder="Creada desde"',
    'data-core-datepicker-placeholder="Creada hasta"',
    'ui_field_classes(\'text\', \'sm\', \'auto\')',
    'hx-target="#cs-cot-region" hx-swap="outerHTML"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"',
    "array_intersect_key(\$_GET, array_flip(['q','st','tp','ag','cli','cia','fd','fh']))",
] as $contract) {
    $assert(str_contains($view, $contract), 'La vista debe conservar y normalizar el contrato de fechas: ' . $contract);
}

foreach ([
    "\$src['fd']", "date(q.created_at) >= ?", "\$src['fh']", "date(q.created_at) <= ?",
    "['k' => 'fd', 'label' => 'Desde '", "['k' => 'fh', 'label' => 'Hasta '",
] as $contract) {
    $assert(str_contains($filters, $contract), 'cs_cot_filters debe aplicar y etiquetar el rango existente: ' . $contract);
}
$assert(str_contains($export, 'cs_cot_filters($src)'), 'La exportación comparte el mismo constructor de filtros del listado.');
$assert(str_contains($export, "\$src['fd']") || str_contains($export, 'cs_cot_filters($src)'), 'La exportación conserva los límites de fechas del listado.');
$assert(str_contains($datepicker, "input[type=\"date\"]:not([data-core-datepicker-skip-auto])"), 'CoreDatepicker auto-monta el input date nativo en vistas y fragmentos.');

$permissions = [];
foreach (($manifest['views'] ?? []) as $candidate) {
    if (($candidate['id'] ?? '') === 'correduria_cotizaciones') $permissions = $candidate['permissions'] ?? [];
}
$assert(in_array('ver', $permissions, true) && in_array('exportar', $permissions, true), 'Se conservan permisos de lectura y exportación.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: filtros de fecha usan primitivas/CoreDatepicker automático y conservan query, HTMX y exportación.\n";
