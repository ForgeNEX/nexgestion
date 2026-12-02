<?php
declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = (string) file_get_contents($moduleRoot . '/views/facturas.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$viewContract = null;
foreach ($manifest['views'] ?? [] as $candidate) {
    if (($candidate['id'] ?? '') === 'gobf_facturas') {
        $viewContract = $candidate;
        break;
    }
}
$assert(is_array($viewContract), 'Falta la vista gobf_facturas del manifiesto.');
foreach (['ver', 'crear', 'editar', 'eliminar', 'exportar'] as $permission) {
    $assert(in_array($permission, $viewContract['permissions'] ?? [], true), "El manifiesto debe conservar {$permission}.");
    if (in_array($permission, ['editar', 'eliminar', 'exportar'], true)) {
        $assert(str_contains($view, "\$canFacturasAction('{$permission}')"), "La vista debe resolver el permiso {$permission} declarado.");
    }
}

$actionPermissions = [];
foreach ($manifest['actions'] ?? [] as $action) {
    if (($action['view'] ?? '') === 'gobf_facturas') {
        $actionPermissions[(string) ($action['id'] ?? '')] = (string) ($action['permission'] ?? '');
    }
}
foreach ([
    'gobf_fac_estado' => 'gobf_facturas.editar',
    'gobf_fac_rectificar' => 'gobf_facturas.editar',
    'gobf_fac_delete' => 'gobf_facturas.eliminar',
    'gobf_fac_pdf' => 'gobf_facturas.exportar',
    'gobf_fac_export' => 'gobf_facturas.exportar',
    'gobf_fac_export_contable' => 'gobf_facturas.exportar',
    'gobf_facdoc_list' => 'gobf_facturas.ver',
    'gobf_facdoc_file' => 'gobf_facturas.ver',
    'gobf_facdoc_save' => 'gobf_facturas.editar',
    'gobf_facdoc_delete' => 'gobf_facturas.editar',
    'gobf_contrato_save' => 'gobf_facturas.editar',
    'gobf_contrato_delete' => 'gobf_facturas.eliminar',
] as $id => $permission) {
    $assert(($actionPermissions[$id] ?? null) === $permission, "Cambió el permiso de servidor esperado para {$id}.");
    $assert(str_contains($view, 'action=' . $id), "La vista debe conservar la acción {$id}.");
}

$assert(str_contains($view, 'ui_field_classes(') && str_contains($view, 'ui_button_classes('), 'Los campos y acciones deben consumir las primitivas del core.');
$assert(str_contains($view, 'data-core-select') && str_contains($view, 'data-core-filepond'), 'Selectores y adjuntos deben usar sus wrappers oficiales.');
$assert(substr_count($view, 'data-core-pines-modal-root="1"') === 2, 'Los dos overlays deben usar Modal CorePines.');
$assert(str_contains($view, "if (\$canEdit): ?><div id=\"go-contrato-modal\""), 'El formulario de contratos debe ocultarse sin editar.');
$assert(str_contains($view, "if (\$canEdit): ?><form hx-boost=\"false\" id=\"go-facdoc-form\""), 'La mutación documental debe ocultarse sin editar.');
$assert(str_contains($view, "(\$canExport ?") && str_contains($view, "if (\$canDelete &&"), 'Exportación y borrado deben quedar condicionados por sus permisos exactos.');
$assert(str_contains($view, "\$canFormSave ?") && str_contains($view, "'gobf_factura_form.editar'"), 'El CTA de alta debe requerir el permiso que despacha el guardado.');
$assert(str_contains($view, 'window.CorePines.openModal(') && str_contains($view, 'window.CorePines.closeModal('), 'Los modales deben abrirse y cerrarse mediante CorePines.');
$assert(str_contains($view, 'hx-target="#go-fac-region"') && str_contains($view, 'hx-swap="outerHTML"'), 'Los filtros deben conservar su destino HTMX.');
$assert(str_contains($view, "['partial' => 'table', 'dir' => \$dir]"), 'La consulta parcial debe conservar sus parámetros.');

echo "OK gob_finanzas facturas permissions and UIX contract\n";
