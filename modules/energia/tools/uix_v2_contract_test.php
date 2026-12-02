<?php

declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$viewPaths = glob($moduleRoot . '/views/*.php') ?: [];
$sources = [];
foreach ($viewPaths as $path) {
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException('No se pudo leer la vista ' . basename($path) . '.');
    }
    $sources[pathinfo($path, PATHINFO_FILENAME)] = $source;
}

$assertContains = static function (string $needle, string $source, string $message): void {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException($message);
    }
};

$assertNotContains = static function (string $needle, string $source, string $message): void {
    if (str_contains($source, $needle)) {
        throw new RuntimeException($message);
    }
};

$source = static function (string $view) use ($sources): string {
    if (!isset($sources[$view])) {
        throw new RuntimeException("No existe la vista {$view}.");
    }
    return $sources[$view];
};

$selectTags = static function (string $viewSource): array {
    preg_match_all('/<select\b[^>]*>/s', $viewSource, $matches);
    return $matches[0] ?? [];
};

$assertPinesSelect = static function (string $view, string $attribute, string $value) use ($source, $selectTags): void {
    $matching = array_values(array_filter(
        $selectTags($source($view)),
        static fn(string $tag): bool => str_contains($tag, $attribute . '="' . $value . '"')
    ));
    if ($matching === []) {
        throw new RuntimeException("{$view} no contiene el selector {$attribute}=\"{$value}\".");
    }
    foreach ($matching as $tag) {
        if (!str_contains($tag, 'data-core-select')
            || !str_contains($tag, 'data-core-select-engine="pines"')
            || !str_contains($tag, 'data-core-select-search="true"')) {
            throw new RuntimeException("{$view} debe usar PineUI buscable para {$attribute}=\"{$value}\".");
        }
    }
};

$assertCompactNativeSelect = static function (string $view, string $attribute, string $value) use ($source, $selectTags): void {
    $matching = array_values(array_filter(
        $selectTags($source($view)),
        static fn(string $tag): bool => str_contains($tag, $attribute . '="' . $value . '"')
    ));
    if ($matching === []) {
        throw new RuntimeException("{$view} no contiene el selector compacto {$attribute}=\"{$value}\".");
    }
    foreach ($matching as $tag) {
        if (!str_contains($tag, 'data-core-select') || str_contains($tag, 'data-core-select-engine="pines"')) {
            throw new RuntimeException("{$view} debe conservar CoreSelect nativo para {$attribute}=\"{$value}\" en filtros o toolbars compactas.");
        }
    }
};

foreach ($sources as $name => $viewSource) {
    $assertNotContains(
        'class="fixed inset-0 z-',
        $viewSource,
        "{$name} conserva un overlay vanilla fuera del contrato CorePines."
    );

    if (str_contains($viewSource, '<select') || str_contains($viewSource, 'data-core-select')) {
        $assertContains(
            'data-core-select-engine="native"',
            $viewSource,
            "{$name} usa selects pero no declara el motor nativo de CoreSelect v2."
        );
        foreach ($selectTags($viewSource) as $tag) {
            if (!str_contains($tag, 'data-core-select')) {
                throw new RuntimeException("{$name} conserva un <select> fuera del contrato CoreSelect.");
            }
        }
    }

    if (str_contains($viewSource, '<table')) {
        $tables = preg_match_all('/<table\b/', $viewSource);
        $semanticTables = preg_match_all('/<table\b[^>]*\bdata-ds-component="table"/', $viewSource);
        if ($tables !== $semanticTables) {
            throw new RuntimeException("{$name} contiene tablas sin intención Theme v2.");
        }
    }
}

$largeCatalogSelectors = [
    'form' => [
        ['name', 'owner_user_id'],
        ['name', 'client_id'],
        ['name', 'representative_ids[]'],
    ],
    'gerencias' => [
        ['name', 'group_id'],
        ['name', 'user_id'],
        ['name', 'director_user_id'],
        ['name', 'manager_user_id'],
        ['name', 'comercializadoras[]'],
    ],
    'tarifas' => [['name', 'comercializadora_id']],
    'comisiones' => [['name', 'comercializadora_id'], ['name', 'tarifa_id'], ['name', 'beneficiario_user_id'], ['name', 'beneficiario_gerencia_id']],
];
foreach ($largeCatalogSelectors as $view => $selectors) {
    foreach ($selectors as [$attribute, $value]) {
        $assertPinesSelect($view, $attribute, $value);
    }
}

$compactNativeSelectors = [
    'panel' => [
        ['id', 'energia-carrier-id-filter'],
        ['id', 'energia-owner'],
        ['id', 'energia-gerencia'],
        ['id', 'energia-tag-filter'],
        ['id', 'energia-director'],
        ['id', 'energia-manager'],
    ],
    'table' => [['name', 'owner_user_id']],
    'calendar' => [['name', 'carrier_id'], ['name', 'gerencia_id']],
    'informes' => [['id', 'energia-inf-director'], ['id', 'energia-inf-manager'], ['id', 'energia-inf-owner']],
    'operaciones' => [['id', 'energia-op-director'], ['id', 'energia-op-manager'], ['id', 'energia-op-owner']],
    'renovaciones' => [['id', 'energia-ren-comercializadora'], ['id', 'energia-ren-director'], ['id', 'energia-ren-manager'], ['id', 'energia-ren-owner']],
    'vencimientos' => [['id', 'energia-venc-comercializadora'], ['id', 'energia-venc-director'], ['id', 'energia-venc-manager'], ['id', 'energia-venc-owner']],
    'tarifas' => [['id', 'energia-tarifas-carrier']],
    'liquidaciones' => [['name', 'liq_owner'], ['name', 'liq_carrier']],
    'liquidacion_detalle' => [['name', 'line_owner'], ['name', 'line_carrier']],
];
foreach ($compactNativeSelectors as $view => $selectors) {
    foreach ($selectors as [$attribute, $value]) {
        $assertCompactNativeSelect($view, $attribute, $value);
    }
}

$operationsSource = $source('operaciones');
if (substr_count($operationsSource, 'ui_field_classes(') !== 5) {
    throw new RuntimeException('Operaciones debe dar piel oficial a sus tres filtros CoreSelect y sus dos fechas CoreDatepicker.');
}
if (substr_count($operationsSource, 'ui_button_classes(') !== 13) {
    throw new RuntimeException('Operaciones debe mantener primitivas oficiales en sus trece acciones con chrome.');
}
if (substr_count($operationsSource, 'ui_render_badge(') !== 2) {
    throw new RuntimeException('Operaciones debe preservar la severidad de desbloqueos y renovaciones con badges semánticos.');
}
$assertContains('"energia-desde": document.getElementById("energia-op-desde")?.value', $operationsSource, 'El filtro desde debe conservar su parámetro HTMX y el binding al CoreDatepicker.');
$assertContains('"energia-hasta": document.getElementById("energia-op-hasta")?.value', $operationsSource, 'El filtro hasta debe conservar su parámetro HTMX y el binding al CoreDatepicker.');
if (substr_count($operationsSource, 'class="text-left"') !== 4) {
    throw new RuntimeException('Las cuatro acciones compuestas de título en Operaciones requieren triage explícito, no conversión ciega a botones compactos.');
}

$assertContains('overflow: visible', $source('form'), 'Las fases del alta deben permitir que el menú PineUI salga de su contenedor.');
$assertContains(':has(.core-select-pines.is-open)', $source('form'), 'La fase activa debe elevar el menú PineUI sobre las secciones siguientes.');
$formSource = $source('form');
if (!preg_match('/<form id="energia-client-create-form".*?<\/form>/s', $formSource, $clientCreateFormMatch)) {
    throw new RuntimeException('No se pudo aislar el formulario del modal Crear cliente para validar sus primitivas.');
}
$clientCreateForm = $clientCreateFormMatch[0];
if (substr_count($clientCreateForm, 'ui_field_classes(') !== 18
    || substr_count($clientCreateForm, "ui_field_classes('select', 'md')") !== 4
    || substr_count($clientCreateForm, "ui_field_classes('text', 'md')") !== 13
    || !str_contains($clientCreateForm, "ui_field_classes('text', 'md', 'block', 'mono')")) {
    throw new RuntimeException('El modal Crear cliente debe aplicar Core UI a sus 18 controles visibles, preservando IBAN mono.');
}
$assertContains('data-core-select-engine="pines"', $clientCreateForm, 'Los representantes deben seguir usando PineUI buscable en el modal Crear cliente.');
$assertContains('name="representative_ids[]"', $clientCreateForm, 'El modal Crear cliente debe conservar la relación de representantes.');

if (!preg_match('/<form id="energia-contract-form".*?<\/form>/s', $formSource, $contractFormMatch)) {
    throw new RuntimeException('No se pudo aislar el formulario principal del contrato.');
}
$contractForm = $contractFormMatch[0];
if (substr_count($contractForm, 'ui_field_classes(') !== 41
    || substr_count($contractForm, "ui_field_classes('select', 'md')") < 10
    || substr_count($contractForm, "ui_field_classes('choice')") !== 3
    || !str_contains($contractForm, "ui_field_classes('text', 'md', 'block', 'mono')")) {
    throw new RuntimeException('Los 41 controles del formulario contractual deben consumir la variante Core correcta, mantener tres declaraciones de elección y declarar IBAN mono.');
}
$assertContains("foreach(['cambio_titular'=>'Cambio de titular','nuevo_suministro'=>'Activación de nuevo suministro','cambio_potencia'=>'Cambio de potencia','factura_electronica'=>'Factura electrónica','autoconsumo'=>'Autoconsumo'] as \$k=>\$lbl)", $contractForm, 'Las cinco solicitudes contractuales deben conservar la plantilla de elección dinámica.');
$assertContains('hx-post="router.php?view=energia_contratos&action=<?php echo s($contractAction); ?>"', $contractForm, 'La migración visual no debe alterar el despacho create/save del contrato.');
$assertContains('hx-target="#main-content" hx-encoding="multipart/form-data" enctype="multipart/form-data"', $contractForm, 'El contrato conserva el destino HTMX y la carga documental multipart.');
$assertContains('data-core-datepicker-value-format="Y-m-d"', $contractForm, 'Las fechas mantienen el formato enviado al action.');
$assertContains('data-core-filepond-multiple="true"', $contractForm, 'Los documentos siguen usando CoreFilePond múltiple.');
if (substr_count($formSource, 'ui_button_classes(') !== 14
    || substr_count($formSource, 'ui_badge_skin_classes(') !== 1) {
    throw new RuntimeException('Las acciones y la insignia de cambios del formulario deben consumir las primitivas Core.');
}
$assertContains("ui_button_classes('danger', 'sm')", $formSource, 'La purga conserva el tono destructivo con la escala oficial de botones.');
$assertContains('data-energia-form-section=', $formSource, 'La navegación de fases conserva sus disparadores.');
$assertContains("scrollIntoView({ behavior: 'smooth'", $formSource, 'Los botones de fase siguen desplazando a su sección sin introducir tabs.');
$assertContains('rel="noopener noreferrer"', $formSource, 'Los enlaces documentales externos conservan su aislamiento.');

$assertNotContains('id="energia-cliente-lookup"', $source('form'), 'El alta contractual no debe conservar un buscador de clientes paralelo a CoreSelect.');
$assertNotContains('id="energia-client-results"', $source('form'), 'El alta contractual no debe renderizar un dropdown local fuera de PineUI.');

foreach (['comercializadoras', 'tarifas', 'comisiones', 'gerencias', 'form', 'contract_detail', 'panel'] as $name) {
    $viewSource = $source($name);
    $assertContains(
        'data-core-pines-modal-root="1"',
        $viewSource,
        "{$name} debe componer sus diálogos con CorePines."
    );
    $assertContains(
        'data-ds-component=',
        $viewSource,
        "{$name} debe expresar intención visual mediante Theme v2."
    );
}

foreach (['comercializadoras', 'tarifas', 'comisiones', 'gerencias', 'form', 'contract_detail'] as $name) {
    $viewSource = $source($name);
    $assertContains(
        'core-pines-modal__form',
        $viewSource,
        "{$name} debe limitar el formulario modal con la región canónica CorePines."
    );
    $assertContains(
        'core-pines-modal__body',
        $viewSource,
        "{$name} debe declarar un cuerpo desplazable CorePines."
    );
    $assertContains(
        'core-pines-modal__footer',
        $viewSource,
        "{$name} debe mantener las acciones visibles en el pie CorePines."
    );
    $assertNotContains(
        'core-pines-modal__content',
        $viewSource,
        "{$name} conserva una región genérica sin el contrato de scroll del cuerpo modal."
    );
}

$assertContains(
    'core-pines-modal__body',
    $source('panel'),
    'panel debe desplazar el catálogo de estados dentro del diálogo.'
);

$panelSource = $source('panel');
if (substr_count($panelSource, 'ui_field_classes(') !== 22
    || substr_count($panelSource, 'ui_button_classes(') !== 16
    || substr_count($panelSource, 'ui_badge_classes(') !== 2
    || substr_count($panelSource, 'ui_badge_skin_classes(') !== 4
    || substr_count($panelSource, 'ui_selectable_classes(') !== 5
    || substr_count($panelSource, 'ui_selected_attribute(') !== 5) {
    throw new RuntimeException('El panel debe vestir 22 campos, 16 declaraciones de acción, dos contadores y cinco declaraciones de selección con las primitives UIX.');
}
$assertContains("['id' => 'altas_mes'", $panelSource, 'Los seis KPI deben mantener una identidad estable para CoreKpiCard.');
$assertContains("['id' => 'desbloqueos'", $panelSource, 'El último KPI debe conservar su identidad CoreKpiCard.');
$assertContains("include __DIR__ . '/../../../views/partials/core_kpi_card.php';", $panelSource, 'El panel debe componer sus métricas con CoreKpiCard.');
$assertContains("ui_field_classes('text', 'sm', 'auto')", $panelSource, 'La barra compacta conserva ancho propio de búsqueda/filtrado con CoreForm.');
$assertContains("ui_field_classes('text', 'md', 'block')", $panelSource, 'El editor de estados conserva la caja de formulario Core.');
$assertContains("ui_badge_classes(\$overdueRenewalCount > 0 ? 'danger' : 'warning', 'soft', 'xs', true)", $panelSource, 'Los vencimientos conservan severidad dinámica con CoreBadge.');
$assertContains("ui_badge_skin_classes('success', 'soft')", $panelSource, 'Los avisos de éxito usan severidad semántica Core.');
$assertContains("ui_badge_skin_classes('danger', 'soft')", $panelSource, 'Los avisos de error usan severidad semántica Core.');
$assertNotContains('bg-amber-500/10', $panelSource, 'El aviso de papelera no debe fijar paleta Tailwind local.');
$assertContains("ui_selectable_classes('segment')", $panelSource, 'La alternancia lista/kanban/papelera debe usar el estado segmentado Core.');
$assertContains("ui_selectable_classes('toggle')", $panelSource, 'Los KPI de filtro deben conservar piel de botón y estado accesible Core.');
$assertContains('data-ds-tone="<?php echo s($metricTone); ?>"', $panelSource, 'El tono de cada métrica debe usar roles Theme V2, no clases Tailwind serializadas.');
$assertNotContains("classList.toggle('bg-tertiary/5', active)", $panelSource, 'La selección KPI no debe mantener una segunda piel dinámica local.');
$assertContains("setAttribute('aria-pressed', String(active))", $panelSource, 'El filtro KPI conserva su estado accesible al cambiar desde JavaScript.');
$assertContains("window.htmx.ajax('GET', isKanban ? 'router.php?view=energia_contratos_kanban' : 'router.php?view=energia_contratos_table'", $panelSource, 'Los filtros mantienen el endpoint y el swap parcial del modo activo.');
$assertContains('hx-target="#main-content"', $panelSource, 'Las acciones de cabecera conservan el destino del shell.');
$assertContains('data-core-list-contract="v1"', $panelSource, 'La bandeja mantiene su adaptador lazy CoreList v1.');

$contractDetailSource = $source('contract_detail');
if (substr_count($contractDetailSource, 'ui_field_classes(') !== 12
    || substr_count($contractDetailSource, 'ui_button_classes(') !== 22
    || substr_count($contractDetailSource, 'ui_badge_classes(') !== 18
    || substr_count($contractDetailSource, 'ui_label_dot_classes(') !== 1
    || substr_count($contractDetailSource, 'ui_label_dot_style(') !== 1) {
    throw new RuntimeException('El expediente debe componer sus 12 campos, acciones, badges semánticos y etiquetas de identidad con primitives Core.');
}
$assertContains('id="energia-contract-detail-root"', $contractDetailSource, 'La raíz HTMX/Alpine del expediente conserva su identidad.');
$assertContains("x-data='{tab: \"resumen\"}'", $contractDetailSource, 'Las pestañas Alpine del expediente mantienen su estado local documentado.');
$assertContains('data-core-pines-modal-root="1"', $contractDetailSource, 'Los formularios siguen montados en CorePines Modal.');
$assertContains('hx-post="router.php?view=energia_contratos&action=update_contract_status"', $contractDetailSource, 'El cambio de estado mantiene su acción HTMX.');
$assertContains('hx-post="router.php?view=energia_contratos&action=save_contract_incident"', $contractDetailSource, 'Las incidencias mantienen su acción HTMX.');
$assertContains('hx-post="router.php?view=energia_contratos&action=save_contract_tags"', $contractDetailSource, 'Las etiquetas mantienen su acción HTMX.');
$assertContains('name="incident_motive"', $contractDetailSource, 'La transición conserva el motivo operativo.');
$assertContains('name="resolution_notes"', $contractDetailSource, 'La resolución conserva sus notas de seguimiento.');
$assertContains('ui_label_dot_style($tagColor)', $contractDetailSource, 'La identidad cromática de etiquetas conserva el dato con la primitive validada del core.');
$assertContains('data-ds-tone="<?php echo s($statusTone); ?>"', $contractDetailSource, 'El estado contractual usa el tono Theme V2 calculado por el módulo.');
$assertNotContains('border-rose-500/30', $contractDetailSource, 'El expediente no fija piel de incidencia con colores Tailwind locales.');
$assertNotContains('bg-violet-500/5', $contractDetailSource, 'La procedencia histórica usa tonos Theme V2 y no colores locales.');

foreach (['comercializadoras', 'tarifas', 'comisiones'] as $name) {
    $assertContains(
        'data-core-pines-tabs="1"',
        $source($name),
        "{$name} debe usar el contrato accesible de tabs de CorePines."
    );
    $assertContains(
        'mountTabs(',
        $source($name),
        "{$name} debe remontar sus tabs cuando la vista o el modal entra por HTMX."
    );
    $assertContains(
        'core-pines-tabs__trigger',
        $source($name),
        "{$name} debe proyectar el estado activo con la clase visual canónica de Tabs."
    );
    $assertContains(
        'core-pines-tabs__panel',
        $source($name),
        "{$name} debe aplicar el contrato de visibilidad a cada panel de Tabs."
    );
}

$tariffsSource = $source('tarifas');
$assertContains(
    'data-energia-tariff-form="1"',
    $tariffsSource,
    'tarifas debe declarar el alcance que adapta sus campos al suministro.'
);
$assertContains(
    'syncTariffSupply',
    $tariffsSource,
    'tarifas debe sincronizar tabs y campos cuando cambia el suministro.'
);
$assertContains(
    "select[name=\"tipo_suministro\"]",
    $tariffsSource,
    'tarifas debe responder al cambio del selector de suministro.'
);
$assertContains(
    "form.addEventListener('change'",
    $tariffsSource,
    'tarifas debe conservar el listener en el formulario cuando el modal se portaliza.'
);
$assertNotContains(
    "root.addEventListener('change'",
    $tariffsSource,
    'tarifas no debe delegar fuera del modal un cambio que ocurre tras portalizarlo.'
);

$assertContains(
    'data-energia-modal-open="energia-gerencia-create-modal"',
    $source('gerencias'),
    'gerencias debe abrir el alta desde un trigger de Modal CorePines.'
);

foreach (['form', 'liquidacion_detalle'] as $name) {
    $assertContains(
        "include __DIR__ . '/../../../views/partials/module_hero.php';",
        $source($name),
        "{$name} debe componer CoreHero desde el parcial compartido."
    );
}

$liquidacionDetailSource = $source('liquidacion_detalle');
if (substr_count($liquidacionDetailSource, 'ui_field_classes(') !== 12
    || substr_count($liquidacionDetailSource, 'ui_button_classes(') !== 53
    || substr_count($liquidacionDetailSource, 'ui_badge_skin_classes(') !== 7
    || substr_count($liquidacionDetailSource, 'ui_selectable_classes(') !== 1) {
    throw new RuntimeException('El detalle de liquidación debe conservar sus doce campos, cincuenta y tres acciones, siete estados y selector de página con primitivas UIX.');
}
$assertContains("aria-current=\"' . (\$pageNumber === \$linePage ? 'page' : 'false') . '\"", $liquidacionDetailSource, 'La paginación debe anunciar la página actual sin pintar el estado localmente.');
$assertContains('$toolbarEsc(ui_button_classes(\'secondary\', \'md\'))', $liquidacionDetailSource, 'La toolbar PHP debe pasar sus botones por la primitive oficial.');
$assertContains('$toolbarEsc(ui_field_classes(\'select\', \'md\', \'auto\'))', $liquidacionDetailSource, 'Los filtros compactos deben conservar CoreSelect y usar la primitive de campo en ancho auto.');
$assertContains('ui_badge_skin_classes(!empty($preflight[\'ok\']) ? \'success\' : \'warning\', \'soft\')', $liquidacionDetailSource, 'El resultado del preflight debe conservar su severidad semántica.');
$assertContains('ui_badge_skin_classes((int) ($preflight[\'counts\'][\'integridad_bloqueos\'] ?? 0) > 0 ? \'warning\' : \'neutral\', \'soft\')', $liquidacionDetailSource, 'Los bloqueos económicos deben conservar su severidad semántica.');
$assertContains("ui_field_classes('textarea', 'md')", $liquidacionDetailSource, 'La revisión de integridad debe conservar su caja de tres filas con Core UI.');
$assertContains("ui_button_classes('secondary', 'md')", $liquidacionDetailSource, 'Las acciones de cabecera deben usar la escala oficial de botones.');
$assertContains("ui_selectable_classes('chip')", $liquidacionDetailSource, 'La página actual debe derivar su estado de la primitive seleccionada.');

$unlocksSource = $source('desbloqueos');
$assertContains('new ListDefinition(', $unlocksSource, 'desbloqueos debe declarar una definición CoreList.');
$assertContains("contractVersion: 'v2'", $unlocksSource, 'desbloqueos debe adoptar el contrato CoreList v2.');
$assertContains('core_list_complete.php', $unlocksSource, 'desbloqueos debe usar el compositor completo de CoreList.');
$assertContains('data-core-list-row', $unlocksSource, 'desbloqueos debe exponer filas semánticas CoreList.');

echo "energia_uix_v2_contract_test: OK\n";
