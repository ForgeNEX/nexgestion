<?php

declare(strict_types=1);

/** Focused contract for the module's error-aware adapter to Core UI fields. */

$root = dirname(__DIR__, 3);
$GLOBALS['pdo'] = new PDO('sqlite::memory:');
$GLOBALS['nexgestion_db_bootstrapped'] = true;
require $root . '/modules/crm_gestion_obras/includes/ui.php';
require $root . '/modules/crm_gestion_obras/includes/export.php';

$cases = [
    'text' => [],
    'select' => [],
    'textarea' => [],
];
$failures = [];

foreach ($cases as $variant => $_) {
    $actual = go_input_cls([], 'field', $variant);
    $expected = ui_field_classes($variant, 'sm');
    if ($actual !== $expected) {
        $failures[] = "{$variant}: el adaptador no delega la variante y el escalón sm en ui_field_classes().";
    }
}

$invalid = go_input_cls(['field' => 'Required'], 'field', 'select');
if ($invalid !== ui_field_classes('select', 'sm') . ' go-invalid') {
    $failures[] = 'select inválido: se perdió el gancho go-invalid o cambió su piel core.';
}

$exportMenu = go_export_menu('router.php?view=obras_demo&action=demo_export', ['q' => 'mortero'], 'Exportar');
$controls = [
    'period' => ['select', 'select'],
    'month' => ['input', 'text'],
    'year' => ['input', 'text'],
    'from' => ['input', 'text'],
    'to' => ['input', 'text'],
];
foreach ($controls as $name => [$tag, $variant]) {
    $pattern = '/<' . $tag . '\\b(?=[^>]*\\bname="' . preg_quote($name, '/') . '")[^>]*\\bclass="([^"]+)"/';
    if (!preg_match($pattern, $exportMenu, $match)) {
        $failures[] = "go_export_menu no emite el control {$name} con class resoluble.";
        continue;
    }
    $expected = ui_field_classes($variant, 'sm');
    if (!str_contains($match[1], $expected)) {
        $failures[] = "go_export_menu no delega {$name} en ui_field_classes({$variant}, sm).";
    }
}

foreach (['csv' => 'secondary', 'xls' => 'secondary', 'pdf' => 'primary'] as $format => $variant) {
    $needle = '<button name="format" value="' . $format . '" class="' . s(ui_button_classes($variant, 'sm')) . '">';
    if (!str_contains($exportMenu, $needle)) {
        $failures[] = "go_export_menu no delega el botón {$format} en ui_button_classes({$variant}, sm).";
    }
}

foreach ([
    'method="POST" action="router.php?view=obras_demo&amp;action=demo_export" hx-boost="false" target="_blank"',
    '<input type="hidden" name="q" value="mortero">',
    'name="format" value="csv"',
    'name="format" value="xls"',
    'name="format" value="pdf"',
    'classList.toggle(\'hidden\',this.value!==\'range\')',
] as $contract) {
    if (!str_contains($exportMenu, $contract)) {
        $failures[] = "go_export_menu cambió el contrato o comportamiento: {$contract}.";
    }
}

$periodCases = [
    [['period' => 'all'], [null, null]],
    [['period' => 'month', 'month' => '2026-02'], ['2026-02-01', '2026-02-28']],
    [['period' => 'year', 'year' => '2024'], ['2024-01-01', '2024-12-31']],
    [['period' => 'range', 'from' => '2026-01-03', 'to' => '2026-02-04'], ['2026-01-03', '2026-02-04']],
];
foreach ($periodCases as [$source, $expectedRange]) {
    [$from, $to] = go_export_period($source);
    if ([$from, $to] !== $expectedRange) {
        $failures[] = 'go_export_period cambió el rango derivado para ' . (string) ($source['period'] ?? 'all') . '.';
    }
}

$presupuestosSource = (string) file_get_contents(__DIR__ . '/../views/presupuestos.php');
foreach ([
    "f.method = 'POST'; f.action = BASE + '&action=pre_export'; f.target = '_blank';",
    "f.innerHTML = '<input type=\"hidden\" name=\"format\" value=\"csv\"><input type=\"hidden\" name=\"period\" value=\"all\">';",
    "i.type = 'hidden'; i.name = 'ids[]'; i.value = id;",
] as $contract) {
    if (!str_contains($presupuestosSource, $contract)) {
        $failures[] = 'La exportación masiva cambió el transporte oculto o el destino de descarga.';
        break;
    }
}

$postventaSource = (string) file_get_contents(__DIR__ . '/../views/postventa.php');
foreach ([
    'data-go-check-all class="<?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'class="go-row-check <?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'name="q"',
    'ui_field_classes(\'text\', \'sm\', \'auto\')',
    'min-w-[230px]',
    'name="abiertas"',
    'id="go-bulk-estado" class="<?= htmlspecialchars(ui_field_classes(\'select\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'id="go-bulk-resp" class="<?= htmlspecialchars(ui_field_classes(\'select\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'name="tipo" class="<?= htmlspecialchars(ui_field_classes(\'select\', \'sm\'), ENT_QUOTES) ?>"',
    'name="responsable_id" class="<?= htmlspecialchars(ui_field_classes(\'select\', \'sm\'), ENT_QUOTES) ?>"',
    'name="fecha_limite"',
    'name="abiertas" value="1"',
    'ui_field_classes(\'choice\', \'sm\', \'auto\')',
    'ui_field_classes(\'text\', \'sm\')',
    'name="descripcion" rows="2" class="<?= htmlspecialchars(ui_field_classes(\'textarea\', \'sm\'), ENT_QUOTES) ?>"',
    'name="evidencias[]" multiple data-core-filepond data-core-filepond-multiple="true"',
    'hx-post="router.php?view=obras_postventa&action=pv_save" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data"',
] as $contract) {
    if (!str_contains($postventaSource, $contract)) {
        $failures[] = 'Postventa debe adoptar las primitives según el tipo y preservar el contrato de filtros, selección, upload y guardado: ' . $contract;
    }
}

$proyectoSource = (string) file_get_contents(__DIR__ . '/../views/proyecto_detalle.php');
foreach ([
    "ui_field_classes('choice', 'sm', 'auto')" => 3,
    "ui_field_classes('select', 'sm')" => 10,
    "ui_field_classes('select', 'sm', 'auto')" => 6,
    "ui_field_classes('text', 'sm')" => 26,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($proyectoSource, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "Proyecto detalle: {$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}
if (str_contains($proyectoSource, '$inputCls')) {
    $failures[] = 'Proyecto detalle conserva el alias local de clases manuales $inputCls.';
}
foreach ([
    '$smallBtn  = s(ui_button_classes(\'secondary\', \'sm\', true)) . \' w-7 h-7\';',
    '$dangerBtn = s(ui_button_classes(\'danger\', \'sm\', true)) . \' w-7 h-7\';',
    '$submitBtn = s(ui_button_classes(\'primary\', \'sm\'));',
    'data-ds-component="progress" class="h-2.5 rounded-full bg-neutral overflow-hidden mt-2"',
    'data-ds-accent="<?= $progreso >= 100 ? \'success\' : \'primary\' ?>" data-ds-accent-role="indicator"',
    'data-ds-accent="<?= $desv[\'pct\'] > 0 ? \'danger\' : \'success\' ?>" data-ds-accent-role="text"',
    'border-secondary/15',
    'border-secondary/10',
    'bg-neutral/60',
    'bg-neutral/50',
    'bg-neutral/70',
    'bg-neutral/40',
    'hover:bg-neutral/30',
    'border-secondary/30',
    'text-tertiary',
    'bg-violet-500',
    'bg-rose-400',
] as $contract) {
    if (!str_contains($proyectoSource, $contract)) {
        $failures[] = 'Proyecto detalle debe delegar la piel en primitives/tokens y conservar paleta de hitos y vencimientos: ' . $contract;
    }
}
if (substr_count($proyectoSource, '$dangerBtn') !== 6 || str_contains($proyectoSource, 'hover:!text-red-600')) {
    $failures[] = 'Proyecto detalle debe usar la variante Core UI danger en sus cinco acciones de eliminación.';
}
if (!str_contains($proyectoSource, "ui_button_classes('secondary', 'sm')) ?>\">Evaluar</button>")) {
    $failures[] = 'La acción Evaluar debe conservar su toggle Alpine con la primitive Core UI secondary.';
}
$compiledCss = (string) file_get_contents($root . '/assets/css/compiled.css');
foreach (['.border-secondary\\/15', '.border-secondary\\/10', '.border-secondary\\/30', '.bg-neutral\\/60', '.bg-neutral\\/50', '.bg-neutral\\/70', '.bg-neutral\\/40', '.hover\\:bg-neutral\\/30:hover', '.text-tertiary'] as $tokenClass) {
    if (!str_contains($compiledCss, $tokenClass)) {
        $failures[] = 'El CSS del CRM no contiene el token requerido por Proyecto detalle: ' . $tokenClass;
    }
}
$filePondInputs = preg_match_all('/\bdata-core-filepond(?=\s|>)/', $proyectoSource);
if ($filePondInputs !== 3) {
    $failures[] = 'Los tres uploads de proyecto detalle deben usar CoreFilePond sin cambiar sus nombres.';
}
if (preg_match_all('/<input\\b(?=[^>]*\\btype="file")(?=[^>]*\\bdata-core-filepond)(?=[^>]*\\bclass=)[^>]*>/s', $proyectoSource) !== 0) {
    $failures[] = 'Los inputs sustituidos por CoreFilePond no deben recibir piel de campo invisible.';
}
$postventaDetalleSource = (string) file_get_contents(__DIR__ . '/../views/postventa_detalle.php');
foreach ([
    "ui_field_classes('select', 'sm', 'auto')" => 2,
    "ui_field_classes('select', 'sm')" => 1,
    "ui_field_classes('text', 'sm')" => 1,
    "ui_field_classes('textarea', 'sm')" => 2,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($postventaDetalleSource, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "Postventa detalle: {$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}
if (str_contains($postventaDetalleSource, '$inputCls')) {
    $failures[] = 'Postventa detalle conserva el alias local de clases manuales $inputCls.';
}
if (preg_match_all('/<input\\b(?=[^>]*\\btype="file")(?=[^>]*\\bdata-core-filepond)(?=[^>]*\\bclass=)[^>]*>/s', $postventaDetalleSource) !== 0) {
    $failures[] = 'El upload de Postventa detalle debe delegar su superficie visual en CoreFilePond.';
}
foreach ([
    'hx-post="<?= s($actUrl(\'pv_estado\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?= s($actUrl(\'pv_asignar\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?= s($actUrl(\'pv_save\')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data"',
    'hx-post="<?= s($actUrl(\'pv_cerrar\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'name="evidencias[]" multiple data-core-filepond data-core-filepond-multiple="true"',
    'name="nota" rows="3" placeholder="Ej. Sustituida la pieza defectuosa y verificado el funcionamiento con el cliente."',
] as $contract) {
    if (!str_contains($postventaDetalleSource, $contract)) {
        $failures[] = 'Postventa detalle cambió payload, ruta HTMX o contrato multipart: ' . $contract;
    }
}
$trabajadoresSource = (string) file_get_contents(__DIR__ . '/../views/trabajadores.php');
foreach ([
    "ui_field_classes('choice', 'sm', 'auto')" => 3,
    "ui_field_classes('select', 'sm', 'auto')" => 3,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($trabajadoresSource, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "Trabajadores: {$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}
foreach ([
    'type="checkbox" data-go-check-all class="<?= s(ui_field_classes(\'choice\', \'sm\', \'auto\')) ?>"',
    'class="go-row-check <?= s(ui_field_classes(\'choice\', \'sm\', \'auto\')) ?>" value="<?= (int)$r[\'id\'] ?>"',
    'name="es_jefe_obra" value="1" class="<?= s(ui_field_classes(\'choice\', \'sm\', \'auto\')) ?>"',
    'id="go-trab-bulk-est" class="<?= s(ui_field_classes(\'select\', \'sm\', \'auto\')) ?>"',
    "goPost(URL + '&action=trab_save', new FormData(form())",
    "goPost(URL + '&action=trab_bulk', { ids: ids, op: 'estado', estado: estado }",
] as $contract) {
    if (!str_contains($trabajadoresSource, $contract)) {
        $failures[] = 'Trabajadores cambió su payload, selección o acción bulk: ' . $contract;
    }
}
$proveedoresSource = (string) file_get_contents(__DIR__ . '/../views/proveedores.php');
foreach ([
    "ui_field_classes('choice', 'sm', 'auto')" => 2,
    "ui_field_classes('select', 'sm', 'auto')" => 2,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($proveedoresSource, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "Proveedores: {$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}
foreach ([
    'type="checkbox" data-go-check-all class="<?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'class="go-row-check <?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\', \'auto\'), ENT_QUOTES) ?>" value="<?= (int)$r[\'id\'] ?>"',
    'id="go-prov-bulk-est" class="<?= s(ui_field_classes(\'select\', \'sm\', \'auto\')) ?>"',
    "goPost(URL + '&action=prov_bulk', { ids: ids, op: 'estado', estado: estado }",
] as $contract) {
    if (!str_contains($proveedoresSource, $contract)) {
        $failures[] = 'Proveedores cambió la selección o el payload de la acción bulk: ' . $contract;
    }
}
$garantiasSource = (string) file_get_contents(__DIR__ . '/../views/garantias.php');
foreach ([
    "ui_field_classes('text', 'sm', 'auto')" => 1,
    "ui_field_classes('choice', 'sm', 'auto')" => 1,
    "ui_field_classes('text', 'sm')" => 1,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($garantiasSource, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "Garantías: {$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}
foreach ([
    'name="q" value="<?= s($q) ?>" placeholder="Buscar obra o cliente…" class="<?= s(ui_field_classes(\'text\', \'sm\', \'auto\')) ?> min-w-[220px]"',
    'name="venc60" value="1" <?= $venc60 ? \'checked\' : \'\' ?> class="<?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'type="number" min="1" name="duracion_meses" id="go-gar-meses"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"',
    'hx-post="router.php?view=obras_garantias&action=gar_save" hx-target="#main-content" hx-swap="innerHTML"',
] as $contract) {
    if (!str_contains($garantiasSource, $contract)) {
        $failures[] = 'Garantías cambió sus filtros, binding, payload o acción: ' . $contract;
    }
}
$iaPanelesSource = (string) file_get_contents(__DIR__ . '/../views/ia_paneles.php');
foreach ([
    "ui_field_classes('text', 'sm', 'auto')" => 2,
    "ui_field_classes('choice', 'sm', 'auto')" => 1,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($iaPanelesSource, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "Paneles IA: {$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}
foreach ([
    'id="go-umbral-<?= (int)$o[\'id\'] ?>"',
    "goPost(BASE + '&action=ia_umbral_save', { id: obraId, umbral: inp.value }",
    'class="go-mer-check <?= s(ui_field_classes(\'choice\', \'sm\', \'auto\')) ?>" value="<?= (int)$r[\'id\'] ?>" onchange="goIaMer.marcar(this)"',
    "document.querySelectorAll('.go-mer-check:checked')",
    'name="q" value="<?= s($q) ?>" placeholder="Buscar en el texto…" class="<?= s(ui_field_classes(\'text\', \'sm\', \'auto\')) ?> min-w-[190px]"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"',
] as $contract) {
    if (!str_contains($iaPanelesSource, $contract)) {
        $failures[] = 'Paneles IA cambió binding, selección o filtro HTMX: ' . $contract;
    }
}
$clientesSource = (string) file_get_contents(__DIR__ . '/../views/clientes.php');
if (substr_count($clientesSource, "ui_field_classes('choice', 'sm', 'auto')") !== 2) {
    $failures[] = 'Clientes debe aplicar choice a los dos filtros Alpine sin cambiar su binding.';
}
foreach ([
    'name="inact" value="1" x-model="inact" class="<?= s(ui_field_classes(\'choice\', \'sm\', \'auto\')) ?> mt-0.5"',
    'name="obra" value="1" x-model="obra" class="<?= s(ui_field_classes(\'choice\', \'sm\', \'auto\')) ?> mt-0.5"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"',
] as $contract) {
    if (!str_contains($clientesSource, $contract)) {
        $failures[] = 'Clientes cambió filtro Alpine o debounce HTMX: ' . $contract;
    }
}
$facturasSource = (string) file_get_contents(__DIR__ . '/../views/facturas.php');
foreach ([
    'type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº, concepto o <?= $esEmitidas ? \'cliente\' : \'proveedor\' ?>…" class="<?= s(ui_field_classes(\'text\', \'sm\')) ?> pl-10 pr-3"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"',
] as $contract) {
    if (!str_contains($facturasSource, $contract)) {
        $failures[] = 'Facturas cambió búsqueda, icono o refresco HTMX: ' . $contract;
    }
}
$facturasProveedorSource = (string) file_get_contents(__DIR__ . '/../views/facturas_proveedor.php');
foreach ([
    'name="fecha" type="date" value="<?= date(\'Y-m-d\') ?>" class="<?= htmlspecialchars(ui_field_classes(\'text\', \'sm\'), ENT_QUOTES) ?>"',
    "goPost(URL + '&action=facp_save', new FormData(form())",
] as $contract) {
    if (!str_contains($facturasProveedorSource, $contract)) {
        $failures[] = 'Facturas proveedor cambió fecha inicial o envío al guardar: ' . $contract;
    }
}
$finanzasSource = (string) file_get_contents(__DIR__ . '/../views/finanzas.php');
if (substr_count($finanzasSource, "ui_field_classes('text', 'sm', 'auto')") !== 2) {
    $failures[] = 'Finanzas debe usar la primitive text/ sm auto en sus dos controles numéricos compactos.';
}
foreach ([
    'id="go-fin-umbral-<?= $oid ?>" value="<?= s(number_format((float)$o[\'umbral_desviacion_pct\'], 1, \',\', \'\')) ?>" inputmode="decimal"',
    'class="<?= s(ui_field_classes(\'text\', \'sm\', \'auto\')) ?> w-14 text-right" title="Umbral de alerta (%)"',
    'id="go-fin-infl-<?= $oid ?>" value="5" inputmode="decimal" class="<?= s(ui_field_classes(\'text\', \'sm\', \'auto\')) ?> w-16 text-right"',
    'goFin.umbral(<?= $oid ?>)',
    'goFin.simular(<?= $oid ?>)',
] as $contract) {
    if (!str_contains($finanzasSource, $contract)) {
        $failures[] = 'Finanzas cambió umbrales, valores por defecto o acciones del simulador: ' . $contract;
    }
}
$prlSource = (string) file_get_contents(__DIR__ . '/../views/prl.php');
if (substr_count($prlSource, "ui_field_classes('text', 'sm')") !== 6) {
    $failures[] = 'PRL debe mantener sus seis campos text/sm, incluidas las dos fechas normalizadas.';
}
foreach ([
    'name="fecha" type="date" value="<?= date(\'Y-m-d\') ?>" class="<?= s(ui_field_classes(\'text\', \'sm\')) ?>"',
    'name="fecha_entrega" type="date" value="<?= date(\'Y-m-d\') ?>" class="<?= s(ui_field_classes(\'text\', \'sm\')) ?>"',
    "goPost(URL + '&action=prl_save', new FormData(f)",
    "goPost(URL + '&action=epi_save', new FormData(f)",
] as $contract) {
    if (!str_contains($prlSource, $contract)) {
        $failures[] = 'PRL cambió las fechas iniciales, el contrato de campo o el envío de formularios: ' . $contract;
    }
}
$trabajadorDetalleSource = (string) file_get_contents(__DIR__ . '/../views/trabajador_detalle.php');
if (substr_count($trabajadorDetalleSource, "ui_field_classes('text', 'sm')") !== 6) {
    $failures[] = 'Ficha de trabajador debe mantener sus seis campos text/sm y normalizar sus dos fechas.';
}
foreach ([
    'name="fecha_entrega" type="date" value="<?= date(\'Y-m-d\') ?>" class="<?= htmlspecialchars(ui_field_classes(\'text\', \'sm\'), ENT_QUOTES) ?>"',
    'name="fecha" type="date" value="<?= date(\'Y-m-d\') ?>" class="<?= htmlspecialchars(ui_field_classes(\'text\', \'sm\'), ENT_QUOTES) ?>"',
    "goPost(URL + '&action=epi_save', new FormData(f)",
    "goPost(URL + '&action=prl_save', new FormData(f)",
] as $contract) {
    if (!str_contains($trabajadorDetalleSource, $contract)) {
        $failures[] = 'Ficha de trabajador cambió fechas iniciales, envío de formularios o acciones: ' . $contract;
    }
}
$bancoPreciosSource = (string) file_get_contents(__DIR__ . '/../views/banco_precios.php');
$catalogoSource = (string) file_get_contents(__DIR__ . '/../views/catalogo.php');
foreach ([
    'Banco de precios' => [$bancoPreciosSource, 'Buscar código o descripción…', 'go-banco-region'],
    'Catálogo' => [$catalogoSource, 'Buscar código o descripción…', 'go-cat-region'],
] as $viewName => [$viewSource, $placeholder, $target]) {
    if (!str_contains($viewSource, 'ui_field_classes(\'text\', \'sm\', \'auto\')')) {
        $failures[] = 'La búsqueda de ' . $viewName . ' debe delegar en text/sm/auto.';
    }
    $searchContract = 'name="q" value="<?= s($q) ?>" ' . ($viewName === 'Catálogo' ? 'aria-label="Buscar código o descripción" ' : '')
        . 'placeholder="' . $placeholder . '" class="<?= s(ui_field_classes(\'text\', \'sm\', \'auto\')) ?> min-w-[220px]"';
    if (!str_contains($viewSource, $searchContract)) {
        $failures[] = $viewName . ' cambió parámetro, valor, placeholder o ancho mínimo de búsqueda.';
    }
    if (!str_contains($viewSource, 'hx-target="#' . $target . '" hx-swap="outerHTML"')
        || !str_contains($viewSource, 'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"')) {
        $failures[] = $viewName . ' cambió el destino o debounce del filtro HTMX.';
    }
}
$certificacionesSource = (string) file_get_contents(__DIR__ . '/../views/certificaciones.php');
foreach ([
    'name="fecha" type="date" value="<?= date(\'Y-m-d\') ?>" class="<?= s(ui_field_classes(\'text\', \'sm\')) ?>"><p data-err="fecha" data-ds-accent="danger" data-ds-accent-role="text"',
    "goPost(URL + '&action=cert_save', new FormData(form())",
    "['id','obra_id','fase','pct_completado','importe','evidencias','fecha']",
] as $contract) {
    if (!str_contains($certificacionesSource, $contract)) {
        $failures[] = 'Certificaciones cambió la fecha inicial, el binding de edición o el guardado: ' . $contract;
    }
}
$comparadorSource = (string) file_get_contents(__DIR__ . '/../views/comparador.php');
foreach ([
    'name="mat" class="<?= htmlspecialchars(ui_field_classes(\'select\', \'sm\', \'auto\'), ENT_QUOTES) ?> min-w-[320px]"',
    'hx-get="router.php?view=obras_comparador" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"',
    'hx-trigger="change"',
] as $contract) {
    if (!str_contains($comparadorSource, $contract)) {
        $failures[] = 'Comparador cambió variante, ancho o navegación del selector de material: ' . $contract;
    }
}
$facturaFormSource = (string) file_get_contents(__DIR__ . '/../views/factura_form.php');
foreach ([
    'value="<?= s($fac[\'numero\'] ?? \'FAC-… (automático al guardar)\') ?>" disabled class="<?= s(ui_field_classes(\'text\', \'sm\')) ?> bg-slate-50 text-slate-500"',
    'hx-post="<?= s($saveUrl) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'name="direccion" value="<?= s($dir) ?>"',
] as $contract) {
    if (!str_contains($facturaFormSource, $contract)) {
        $failures[] = 'Formulario de factura cambió el campo calculado, dirección o guardado HTMX: ' . $contract;
    }
}
$pedidosSource = (string) file_get_contents(__DIR__ . '/../views/pedidos.php');
foreach ([
    'name="fecha" type="date" value="<?= date(\'Y-m-d\') ?>" class="<?= s(ui_field_classes(\'text\', \'sm\')) ?>"><p data-err="fecha"',
    "goPost(URL + '&action=ped_save', new FormData(form())",
] as $contract) {
    if (!str_contains($pedidosSource, $contract)) {
        $failures[] = 'Pedidos cambió la fecha inicial, validación o envío de alta: ' . $contract;
    }
}
$pipelineSource = (string) file_get_contents(__DIR__ . '/../views/pipeline.php');
foreach ([
    'name="imp" value="<?= s((string)($_GET[\'imp\'] ?? \'\')) ?>" inputmode="decimal" placeholder="Importe mínimo…"',
    'class="<?= htmlspecialchars(ui_field_classes(\'text\', \'sm\', \'auto\'), ENT_QUOTES) ?> w-40 pl-8 pr-2" style="padding-left:32px"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=imp]"',
] as $contract) {
    if (!str_contains($pipelineSource, $contract)) {
        $failures[] = 'Pipeline cambió el filtro de importe, anchura/icono o refresco: ' . $contract;
    }
}
$preventasSource = (string) file_get_contents(__DIR__ . '/../views/preventas.php');
foreach ([
    'name="fecha" type="date" value="<?= date(\'Y-m-d\') ?>" class="<?= htmlspecialchars(ui_field_classes(\'text\', \'sm\'), ENT_QUOTES) ?>"',
    "goPost(URL + '&action=preventa_save', new FormData(form())",
] as $contract) {
    if (!str_contains($preventasSource, $contract)) {
        $failures[] = 'Preventas cambió la fecha inicial o la acción de guardado: ' . $contract;
    }
}
$proyectoFormSource = (string) file_get_contents(__DIR__ . '/../views/proyecto_form.php');
foreach ([
    'value="<?= s(number_format((float)$obra[\'importe_contratado\'], 2, \',\', \'.\')) ?>" disabled class="<?= s(ui_field_classes(\'text\', \'sm\')) ?> bg-slate-50 text-slate-500"',
    'hx-post="<?= s($saveUrl) ?>" hx-target="#main-content" hx-swap="innerHTML"',
] as $contract) {
    if (!str_contains($proyectoFormSource, $contract)) {
        $failures[] = 'Proyecto form cambió el baseline bloqueado o el guardado de obra: ' . $contract;
    }
}
$tarifasSource = (string) file_get_contents(__DIR__ . '/../views/tarifas.php');
foreach ([
    'type="checkbox" name="preferido" value="1" class="<?= s(ui_field_classes(\'choice\', \'sm\', \'auto\')) ?>"',
    "goPost(URL + '&action=tarifa_save', new FormData(f)",
] as $contract) {
    if (!str_contains($tarifasSource, $contract)) {
        $failures[] = 'Tarifas cambió el choice de proveedor preferido o la acción de guardado: ' . $contract;
    }
}
$tesoreriaSource = (string) file_get_contents(__DIR__ . '/../views/tesoreria.php');
foreach ([
    'name="fecha_prevista" type="date" value="<?= date(\'Y-m-d\') ?>" class="<?= s(ui_field_classes(\'text\', \'sm\')) ?>"><p data-err="fecha_prevista" data-ds-accent="danger" data-ds-accent-role="text"',
    'goPost(URL + \'&action=\' + action, new FormData(form())',
] as $contract) {
    if (!str_contains($tesoreriaSource, $contract)) {
        $failures[] = 'Tesorería cambió la fecha inicial, feedback o envío al guardar: ' . $contract;
    }
}
$proyectosSource = (string) file_get_contents(__DIR__ . '/../views/proyectos.php');
foreach ([
    "ui_field_classes('choice', 'sm', 'auto')" => 3,
    "ui_field_classes('text', 'sm', 'auto')" => 1,
    "ui_field_classes('select', 'sm', 'auto')" => 4,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($proyectosSource, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "Proyectos: {$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}
foreach ([
    'type="checkbox" data-go-check-all class="<?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'class="go-row-check <?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\', \'auto\'), ENT_QUOTES) ?>" value="<?= (int)$r[\'id\'] ?>"',
    'name="q" value="<?= s($q) ?>" placeholder="Buscar nº, obra o cliente…" class="<?= s(ui_field_classes(\'text\', \'sm\', \'auto\')) ?> min-w-[220px]"',
    'name="retra" value="1" <?= $retra ? \'checked\' : \'\' ?> class="<?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'id="go-bulk-estado" class="<?= s(ui_field_classes(\'select\', \'sm\', \'auto\')) ?>"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"',
    'goPost(\'router.php?view=obras_proyectos&action=obra_bulk\', { ids: ids, op: \'estado\', estado: estado }',
] as $contract) {
    if (!str_contains($proyectosSource, $contract)) {
        $failures[] = 'Proyectos cambió el contrato de búsqueda, selección o bulk HTMX: ' . $contract;
    }
}
foreach ([
    'hx-post="<?= s($actUrl(\'obra_estado\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?= s($actUrl(\'crono_save\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?= s($actUrl(\'tarea_save\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?= s($actUrl(\'sub_eval\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?= s($actUrl(\'sub_hito_save\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?= s($actUrl(\'doc_save\')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data"',
    'hx-post="<?= s($actUrl(\'inc_save\')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data"',
    'hx-post="<?= s($actUrl(\'obra_certificar\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?= s($actUrl(\'obra_cerrar\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'name="evidencias[]" multiple data-core-filepond data-core-filepond-multiple="true"',
    'name="fichero" data-core-filepond',
    'onchange="this.form.requestSubmit()"',
] as $contract) {
    if (!str_contains($proyectoSource, $contract)) {
        $failures[] = 'Proyecto detalle cambió el contrato de formularios, payloads, HTMX o evidencias: ' . $contract;
    }
}
$modalContracts = [
    'certificación' => [
        'id="go-modal-cert" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"',
        'aria-labelledby="go-modal-cert-title" tabindex="-1" data-core-pines-modal-dialog="1"',
        'onclick="window.CorePines.openModal(\\\'go-modal-cert\\\', { initialFocus: \\\'#go-cert-fase\\\' })"',
        'data-core-pines-modal-close="1"',
        'name="obra_id" value="<?= $id ?>"',
        'name="fase" value="Avance de obra al <?= s(go_pct($progreso, 1)) ?>"',
        'name="pct_completado"',
        'name="importe"',
        'name="fecha"',
        'name="evidencias"',
    ],
    'cierre' => [
        'id="go-modal-cerrar" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"',
        'aria-labelledby="go-modal-cerrar-title" tabindex="-1" data-core-pines-modal-dialog="1"',
        'onclick="window.CorePines.openModal(\\\'go-modal-cerrar\\\', { initialFocus: \\\'#go-cerrar-estado\\\' })"',
        'name="id" value="<?= $id ?>"',
        'name="estado"',
        'name="fecha_fin_real" value="<?= s($hoy) ?>"',
        'core-pines-modal__primary-action">Cerrar obra',
    ],
];
foreach ($modalContracts as $name => $contracts) {
    foreach ($contracts as $contract) {
        if (!str_contains($proyectoSource, $contract)) {
            $failures[] = "Modal de {$name} dejó de cumplir CorePines o cambió su formulario: {$contract}";
        }
    }
}
foreach ([
    'hx-post="<?= s($actUrl(\'obra_certificar\')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form"',
    'hx-post="<?= s($actUrl(\'obra_cerrar\')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form"',
    'class="core-pines-modal__body grid gap-3"',
    'class="core-pines-modal__footer"',
    'El cronograma marca <?= go_pct($progreso, 1) ?> de progreso: revisa que no queden fases pendientes.',
] as $contract) {
    if (!str_contains($proyectoSource, $contract)) {
        $failures[] = 'Proyecto detalle perdió la estructura CorePines, HTMX o el aviso semántico: ' . $contract;
    }
}
if (str_contains($proyectoSource, 'modalCert') || str_contains($proyectoSource, 'modalCerrar') || str_contains($proyectoSource, 'x-show="modal')) {
    $failures[] = 'Los modales de proyecto conservan estado Alpine o visibilidad legacy en lugar de CorePines.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: las vistas normalizadas consumen primitives y conservan filtros, acciones, upload, selección y rangos de periodo.\n";
