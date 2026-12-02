<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$viewPath = $root . '/modules/google_bussines/views/seo.php';
$view = file_get_contents($viewPath);
if ($view === false) {
    throw new RuntimeException('No se pudo leer la vista SEO de Google Business.');
}

$checks = [
    'permiso de lectura intacto' => "gb_require('ver');",
    'partial conserva región y URL de recarga' => "['partial' => 'table', 'listing_id' => \$listingId]",
    'región HTMX conserva su identificador' => 'id="gb-seo-region"',
    'payload keyword mantiene nombres contractuales' => 'name="listing_id" value="<?= $listingId ?>"',
    'payload keyword mantiene campos del action' => "name=\"keyword\"",
    'payload competidor mantiene campos del action' => "name=\"categoria_principal\"",
    'CoreForm usa variantes por tipo de campo' => "ui_field_classes('text', 'sm')",
    'CoreChoice normaliza checkboxes de formulario y gráfica' => "ui_field_classes('choice')",
    'CoreSelect conserva select nativo y su nombre' => 'name="tendencia" data-core-select data-core-select-engine="native"',
    'label keyword queda asociado a ID único' => "\$seoLabel('Keyword', 'gb-seo-keyword', true)",
    'control keyword conserva ID para el label' => 'id="gb-seo-keyword"',
    'insignias usan acentos semánticos' => "ui_badge_classes('danger', 'soft', 'xs')",
    'dificultad declara progreso accesible y semántico' => 'data-ds-accent-role="indicator" class="h-full rounded-full"',
    'botones consumen la primitive del core' => "ui_button_classes('primary', 'sm')",
    'toggle de vigilancia declara selección accesible' => "ui_selected_attribute(\$onVig, 'pressed')",
    'modal declara raíz CorePines y diálogo accesible' => 'data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"',
    'modal delega apertura y foco a CorePines' => "window.CorePines.openModal(m, { initialFocus: '[name=\"nombre\"]' })",
    'modal delega cierre programático a CorePines' => 'window.CorePines.closeModal(m)',
    'cierres declarativos usan el contrato CorePines' => 'data-core-pines-modal-close="1"',
    'errores siguen ligados a los nombres del action' => 'data-err-for="distancia_km"',
    'formularios siguen enviándose por gbPost y FormData' => "new FormData(f)",
    'guardia de inicialización preserva swaps repetidos' => 'if (window.__gbSeoInit) return;',
];

$failures = [];
foreach ($checks as $label => $needle) {
    if (!str_contains($view, $needle)) {
        $failures[] = $label;
    }
}

$legacy = [
    'alias de campo local no sustituye CoreForm' => 'gb_input_cls(',
    'modal no conserva apertura por clases propias' => "m.classList.remove('hidden')",
    'modal no conserva cierre de escape duplicado' => "document.addEventListener('keydown'",
];
foreach ($legacy as $label => $needle) {
    if (str_contains($view, $needle)) {
        $failures[] = $label;
    }
}

foreach (['keyword_save', 'keyword_delete', 'keyword_track', 'competidor_save', 'competidor_delete', 'competidor_toggle', 'seo_export'] as $action) {
    if (!str_contains($view, "'" . $action . "'") && !str_contains($view, 'action=' . $action)) {
        $failures[] = 'acción declarada sin referencia: ' . $action;
    }
}

if ($failures !== []) {
    fwrite(STDERR, 'FALLO — ' . implode('; ', $failures) . PHP_EOL);
    exit(1);
}

echo 'OK — ' . count($checks) . ' contratos y ' . count($legacy) . ' regresiones de SEO verificados.' . PHP_EOL;
