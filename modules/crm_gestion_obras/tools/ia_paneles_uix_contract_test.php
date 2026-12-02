<?php

declare(strict_types=1);

$source = (string) file_get_contents(__DIR__ . '/../views/ia_paneles.php');
$manifest = json_decode((string) file_get_contents(__DIR__ . '/../manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$actions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    if (isset($action['id'])) {
        $actions[$action['id']] = $action;
    }
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

foreach ([
    'ia_panel_save' => [['POST'], 'obras_ia_paneles.editar'],
    'ia_panel_delete' => [['POST'], 'obras_ia_paneles.eliminar'],
    'ia_riesgo_gestionar' => [['POST'], 'obras_ia_paneles.editar'],
    'ia_umbral_save' => [['POST'], 'obras_ia_paneles.editar'],
    'ia_recalcular' => [['POST'], 'obras_ia_paneles.editar'],
    'ia_informe' => [['GET', 'POST'], 'obras_ia_paneles.exportar'],
    'ia_mercado_export' => [['GET', 'POST'], 'obras_ia_paneles.exportar'],
] as $id => [$methods, $permission]) {
    $action = $actions[$id] ?? null;
    $assert(is_array($action), "manifest declara {$id}");
    $assert(($action['methods'] ?? []) === $methods, "{$id} conserva métodos");
    $assert(($action['permission'] ?? null) === $permission, "{$id} conserva permiso");
}

foreach ([
    "go_require('ver')",
    "['kpis', 'riesgos', 'mercado', 'sentimiento']",
    "'partial' => 'widgets'",
    "'partial' => 'riesgos_table'",
    "'partial' => 'mercado_table'",
    "'partial' => 'sent_table'",
    '$_GET[\'partial\'] ?? \'\'',
    "action=ia_panel_save",
    "action=ia_panel_delete",
    "action=ia_recalcular",
    "action=ia_riesgo_gestionar",
    "action=ia_umbral_save",
    "partial=mercado_comparar",
    "target: '#go-ia-comp', swap: 'innerHTML'",
    "hx-target=\"#go-ia-riesgos-region\" hx-swap=\"outerHTML\"",
    "hx-target=\"#go-ia-mercado-region\" hx-swap=\"outerHTML\"",
    "hx-target=\"#go-ia-sent-region\" hx-swap=\"outerHTML\"",
    'go_badge_tone((string) $d[\'color\'])',
    'ui_badge_classes($tone, \'soft\', \'sm\')',
    'data-ds-tone="warning"',
    'data-ds-component="progress"',
    'data-ds-accent-role="indicator"',
    'ui_button_classes(\'primary\', \'sm\')',
    'ui_button_classes(\'secondary\', \'sm\')',
] as $contract) {
    $assert(str_contains($source, $contract), 'vista conserva/adopta contrato: ' . $contract);
}

if (preg_match('/\b(?:bg|text|border|divide|ring)-(?:slate|gray|indigo|violet|rose|emerald|amber|red|sky|blue|teal|orange|purple|fuchsia|lime|yellow)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source)) {
    throw new RuntimeException('ia_paneles.php conserva clases de paleta física fuera de tokens/roles.');
}

fwrite(STDOUT, "crm_gestion_obras_ia_paneles_uix_contract_test: OK\n");
