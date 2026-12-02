<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = file_get_contents($root . '/modules/google_bussines/views/radar.php');
$manifestJson = file_get_contents($root . '/modules/google_bussines/manifest.json');
if ($view === false) {
    throw new RuntimeException('No se pudo leer la vista Radar de Google Business.');
}
$manifest = json_decode($manifestJson ?: '', true, 512, JSON_THROW_ON_ERROR);

$checks = [
    'permiso del radar se conserva' => "gb_require('ver');",
    'select conserva CoreSelect nativo' => 'name="frecuencia" data-core-select data-core-select-engine="native"',
    'campos del formulario usan CoreForm' => "ui_field_classes('text', 'sm')",
    'selector de opciones usa CoreChoice' => "ui_field_classes('choice')",
    'labels de controles quedan asociados' => 'for="gb-radar-max-competidores"',
    'errores conservan claves del action' => 'data-err-for="max_competidores"',
    'modal de configuración declara CorePines accesible' => 'id="gb-radar-config-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"',
    'modal de resultados declara CorePines accesible' => 'id="gb-radar-result-modal" data-core-pines-modal-root="1"',
    'modal conserva diálogo y nombre accesible' => 'role="dialog" aria-modal="true" aria-labelledby="gb-radar-config-title"',
    'apertura delega foco al core' => "window.CorePines.openModal('gb-radar-config-modal', { initialFocus: '[name=\"frecuencia\"]' })",
    'montaje de modales es idempotente de CorePines' => 'window.CorePines.mountModals(modalScope)',
    'badges de prioridad usan tonos semánticos' => 'ui_badge_classes($prio[\'tone\'], \'soft\', \'xs\')',
    'acciones usan CoreButton' => "ui_button_classes('primary', 'sm')",
    'configuración conserva payload y submit delegado' => "new FormData(f)",
    'gráfica y listener de fragmento conservan ciclo actual' => 'if (window.__gbRadarInit) return;',
];

$failures = [];
foreach ($checks as $label => $needle) {
    if (!str_contains($view, $needle)) {
        $failures[] = $label;
    }
}

$legacy = [
    'no mantiene overlays Alpine propios' => 'x-show="cfgOpen"',
    'no mantiene el cierre externo duplicado' => '@click.outside=',
    'no mantiene campos con clase local del módulo' => 'gb_input_cls(',
];
foreach ($legacy as $label => $needle) {
    if (str_contains($view, $needle)) {
        $failures[] = $label;
    }
}

foreach ([
    'radar_analyze', 'radar_config_save', 'radar_rec_tarea', 'radar_rec_post',
    'radar_rec_descartar', 'alerta_leida', 'alertas_leidas', 'radar_informe', 'radar_export',
] as $action) {
    if (!str_contains($view, "'" . $action . "'") && !str_contains($view, 'action=' . $action)) {
        $failures[] = 'acción declarada sin referencia: ' . $action;
    }
}

$viewDeclaration = null;
foreach (($manifest['views'] ?? []) as $declaration) {
    if (($declaration['id'] ?? '') === 'gb_radar') {
        $viewDeclaration = $declaration;
        break;
    }
}
if (!in_array('ver', $viewDeclaration['permissions'] ?? [], true)) {
    $failures[] = 'el manifiesto no conserva permiso gb_radar.ver';
}
$actionContracts = [
    'radar_analyze' => ['gb_radar.editar', ['POST']],
    'radar_config_save' => ['gb_radar.gestionar', ['POST']],
    'radar_rec_tarea' => ['gb_radar.crear', ['POST']],
    'radar_rec_post' => ['gb_radar.crear', ['POST']],
    'radar_rec_descartar' => ['gb_radar.editar', ['POST']],
    'alerta_leida' => ['gb_radar.editar', ['POST']],
    'alertas_leidas' => ['gb_radar.editar', ['POST']],
    'radar_informe' => ['gb_radar.ver', ['POST']],
    'radar_export' => ['gb_radar.ver', ['POST']],
];
$manifestActions = [];
foreach (($manifest['actions'] ?? []) as $declaration) {
    $manifestActions[(string)($declaration['id'] ?? '')] = $declaration;
}
foreach ($actionContracts as $id => [$permission, $methods]) {
    $declaration = $manifestActions[$id] ?? null;
    if ($declaration === null
        || ($declaration['view'] ?? '') !== 'gb_radar'
        || ($declaration['permission'] ?? '') !== $permission
        || array_values($declaration['methods'] ?? []) !== $methods
    ) {
        $failures[] = 'contrato de manifest alterado para ' . $id;
    }
}

if ($failures !== []) {
    fwrite(STDERR, 'FALLO — ' . implode('; ', $failures) . PHP_EOL);
    exit(1);
}

echo 'OK — ' . count($checks) . ' contratos, ' . count($legacy) . ' regresiones y 9 actions/permisos del manifest verificados.' . PHP_EOL;
