<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/comunicaciones.php');
$comboSource = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/mod_comunicaciones.php');
$coreHelpers = (string)file_get_contents(__DIR__ . '/../helpers.php');
$failures = [];

$variants = [
    "ui_field_classes('text', 'sm', 'auto')" => 3,
    "ui_field_classes('text', 'sm')" => 10,
    "ui_field_classes('select', 'sm')" => 11,
    "ui_field_classes('textarea', 'sm')" => 2,
    "ui_field_classes('textarea', 'sm', 'block', 'mono')" => 1,
    "ui_field_classes('choice')" => 2,
];
foreach ($variants as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

foreach ([
    'name="from" value="<?php echo s((string)($_GET[\'from\'] ?? \'\')); ?>" class="<?= htmlspecialchars(ui_field_classes(\'text\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'name="to" value="<?php echo s((string)($_GET[\'to\'] ?? \'\')); ?>" class="<?= htmlspecialchars(ui_field_classes(\'text\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'name="scheduled_at" required min="<?php echo s(date(\'Y-m-d\\TH:i\')); ?>" class="<?= htmlspecialchars(ui_field_classes(\'text\', \'sm\'), ENT_QUOTES) ?>"',
    'name="body" rows="8" required class="<?= htmlspecialchars(ui_field_classes(\'textarea\', \'sm\', \'block\', \'mono\'), ENT_QUOTES) ?>"',
    'class="cs-auto-toggle sr-only peer"',
    'aria-label="<?php echo (int)$r[\'is_active\'] ? \'Desactivar regla\' : \'Activar regla\'; ?>"',
    "ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>\" title=\"Editar\"",
    'name="is_active" value="1" checked class="<?= htmlspecialchars(ui_field_classes(\'choice\'), ENT_QUOTES) ?>"',
    'name="is_active" value="1" <?php echo (int)($editRule[\'is_active\'] ?? 1) ? \'checked\' : \'\'; ?> class="<?= htmlspecialchars(ui_field_classes(\'choice\'), ENT_QUOTES) ?>"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"',
    'hx-target="#cs-comm-region" hx-swap="outerHTML"',
    "'cs-comm-log-form':  ['comm_log', 'registro']",
    "'cs-comm-plan-form': ['comm_schedule', 'registro']",
    "'cs-tpl-form':       ['tpl_save', 'plantillas']",
    'new FormData(e.target)',
    'hx-target="#main-content" hx-swap="innerHTML" class="space-y-3"',
    '<button type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'sm\'), ENT_QUOTES) ?> core-pines-modal__primary-action"><i data-lucide="save" class="w-3.5 h-3.5"></i>Registrar</button>',
    '<button type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'sm\'), ENT_QUOTES) ?> core-pines-modal__primary-action"><i data-lucide="calendar-check" class="w-3.5 h-3.5"></i>Planificar</button>',
    '<button type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'sm\'), ENT_QUOTES) ?> core-pines-modal__primary-action"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar plantilla</button>',
    '<button type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'sm\'), ENT_QUOTES) ?>">',
    'class="<?= htmlspecialchars(ui_button_classes(\'secondary\', \'sm\'), ENT_QUOTES) ?>">Cancelar</a>',
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Comunicaciones cambió variante, geometría, binding, envío o semántica HTMX: ' . $contract;
    }
}

if (substr_count($source, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'") !== 1
    || str_contains($source, 'cs_kpis(')) {
    $failures[] = 'Comunicaciones debe componer CoreKpiCard y dejar de usar cs_kpis.';
}
foreach ([
    'comunicaciones_hoy', 'comunicaciones_7_dias', 'comunicaciones_planificadas',
    'comunicaciones_canal_principal',
] as $kpiId) {
    if (!str_contains($source, "'id' => '{$kpiId}'")) $failures[] = "Falta la identidad estable {$kpiId}.";
}
if (substr_count($source, "'target' => '#cs-comm-region', 'swap' => 'outerHTML'") !== 4) {
    $failures[] = 'Los drill-downs declarados deben conservar target/swap de la región de comunicaciones.';
}
if (!str_contains($source, "if (\$topKey !== '')")
    || !str_contains($source, "'hint' => \$topKey !== '' ? \$topPct . ' % de ' . \$kAll . ' comunicaciones' : 'Sin datos'")) {
    $failures[] = 'Canal principal debe conservar condición de navegación y contexto de proporción/sin datos.';
}
if (!str_contains($source, "'value' => \$topKey !== '' ? (cs_channels()[\$topKey]['label'] ?? \$topKey) : '—'")) {
    $failures[] = 'Canal principal entrega el valor al partial para el escape de salida CoreKpiCard.';
}
if (substr_count($source, "array_unique([...\$remove, 'nuevo', 'partial'])") !== 1) {
    $failures[] = 'El fallback completo debe preservar tab=registro y quitar solo partial/estado local nuevo.';
}

if (substr_count($source, "ui_button_classes('primary', 'sm')") < 4) {
    $failures[] = 'Los cuatro envíos de comunicaciones deben usar botones primarios compactos.';
}

$modalTitles = [
    'cs-comm-log-modal' => 'cs-comm-log-title',
    'cs-comm-plan-modal' => 'cs-comm-plan-title',
    'cs-tpl-modal' => 'cs-tpl-modal-title',
    'cs-tpl-preview-modal' => 'cs-tpl-preview-title',
];
foreach ($modalTitles as $modalId => $titleId) {
    if (!str_contains($source, 'id="' . $modalId . '" data-core-pines-modal-root="1"')
        || !str_contains($source, 'aria-labelledby="' . $titleId . '"')) {
        $failures[] = "{$modalId} debe adoptar el root/modal accesible de CorePines con una etiqueta estable.";
    }
}
if (!str_contains($source, 'window.CorePines.openModal(m, { initialFocus: initialFocus })')
    || !str_contains($source, 'window.CorePines.closeModal(m)')
    || str_contains($source, 'cs-comm-overlay')
    || str_contains($source, 'data-cs-comm-close')) {
    $failures[] = 'Las comunicaciones deben abrir/cerrar sus overlays mediante CorePines, no mediante un runtime modal local.';
}
foreach (['text-slate-', 'text-indigo-', 'text-emerald-', 'text-blue-', 'text-purple-', 'text-orange-', 'text-red-', 'bg-slate-', 'bg-indigo-', 'border-slate-', 'hover:bg-indigo-'] as $legacyPalette) {
    if (str_contains($source, $legacyPalette)) {
        $failures[] = 'Comunicaciones conserva paleta fija en vez de tokens o roles semánticos: ' . $legacyPalette;
    }
}
foreach ([
    "data-ds-accent=\"success\" data-ds-accent-role=\"text\"",
    "data-ds-accent=\"info\" data-ds-accent-role=\"text\"",
    "data-ds-accent=\"warning\" data-ds-accent-role=\"link\"",
    "data-ds-accent=\"danger\" data-ds-accent-role=\"text\"",
    "'secondary', 'sm'",
    "'primary', 'sm'",
] as $semanticContract) {
    if (!str_contains($source, $semanticContract)) {
        $failures[] = 'Falta un rol temático de dirección/estado o una variante core de acción: ' . $semanticContract;
    }
}

if (substr_count($source, "cs_badge_tone(\$chM['color'])") !== 2
    || substr_count($source, "ui_badge_skin_classes(\$chTone, 'soft')") !== 2
    || str_contains($source, "\$chC['badge']")
    || !str_contains($coreHelpers, 'function ui_badge_skin_classes(')) {
    $failures[] = 'Los chips de canal de registro y plantilla deben conservar geometría e icono y derivar sus tonos semánticos al core.';
}

foreach ([
    "class=\"' . s(ui_field_classes('text', 'sm')) . ' pl-8 pr-3\">'",
    "function cs_client_combobox(string \$hiddenName = 'client_id', ?int \$preId = null",
    's($hiddenName)',
    'data-combo-id>',
    "autocomplete=\"off\" data-combo-input",
    "fetch('router.php?view=correduria_clientes&action=cli_search&q='",
    "box.querySelector('[data-combo-id]').value = opt.getAttribute('data-id')",
    "box.querySelector('[data-combo-input]').value = opt.getAttribute('data-name')",
] as $contract) {
    if (!str_contains($comboSource, $contract)) {
        $failures[] = 'El combobox de cliente cambió primitiva, geometría, payload o comportamiento de selección: ' . $contract;
    }
}

if (str_contains($source, '$inCls') || str_contains($source, "ui_field_label_classes('md')")) {
    $failures[] = 'Comunicaciones conserva el alias text genérico o aplica clases de etiqueta a un control interactivo.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Comunicaciones compone CoreKpiCard y conserva canales, filtros, formularios, bindings y HTMX.\n";
