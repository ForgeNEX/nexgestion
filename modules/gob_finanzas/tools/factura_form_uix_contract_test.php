<?php
declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = (string) file_get_contents($moduleRoot . '/views/factura_form.php');
$list = (string) file_get_contents($moduleRoot . '/views/facturas.php');
$actionSource = (string) file_get_contents($moduleRoot . '/actions/gobf_fac_save.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$formView = null;
foreach ($manifest['views'] ?? [] as $candidate) {
    if (($candidate['id'] ?? '') === 'gobf_factura_form') {
        $formView = $candidate;
        break;
    }
}
$assert(is_array($formView), 'Falta la vista gobf_factura_form del manifiesto.');
$assert(in_array('crear', $formView['permissions'] ?? [], true) && in_array('editar', $formView['permissions'] ?? [], true), 'La vista debe conservar sus permisos de acceso.');

$saveAction = null;
foreach ($manifest['actions'] ?? [] as $candidate) {
    if (($candidate['id'] ?? '') === 'gobf_fac_save' && ($candidate['view'] ?? '') === 'gobf_factura_form') {
        $saveAction = $candidate;
        break;
    }
}
$assert(is_array($saveAction), 'Falta el despacho gobf_fac_save desde gobf_factura_form.');
$assert(($saveAction['permission'] ?? '') === 'gobf_factura_form.editar', 'El permiso de pantalla debe coincidir con el permiso del dispatcher del POST.');
$assert(in_array('POST', $saveAction['methods'] ?? [], true), 'El guardado debe seguir limitado a POST.');
$assert(str_contains($actionSource, "'gobf_factura_form.editar'"), 'El guard interno debe aceptar el permiso exacto despachado por el router.');
$assert(str_contains($view, "tienePermiso('gob_finanzas', 'gobf_factura_form.editar'"), 'La vista debe ocultar el formulario cuando no se permite guardar.');
$assert(str_contains($view, 'La acción de guardado requiere el permiso'), 'La denegación debe explicar el contrato que bloquea el guardado.');
$assert(str_contains($list, "tienePermiso('gob_finanzas', 'gobf_factura_form.editar'") && str_contains($list, '$canFormSave ?'), 'El CTA debe requerir el permiso efectivo del dispatcher.');

$assert(str_contains($view, 'hx-post="<?= s($saveUrl) ?>" hx-target="#main-content" hx-swap="innerHTML"'), 'El endpoint y destino HTMX del guardado deben conservarse.');
$assert(str_contains($view, "'&action=gobf_fac_save'"), 'La acción pública de guardado debe conservarse.');
foreach (['id', 'direccion', 'client_id', 'proveedor_id', 'numero', 'pedido_id', 'condicion_pago', 'obra_id', 'forma_pago', 'concepto', 'base', 'iva_pct', 'fecha', 'vencimiento'] as $name) {
    $assert(str_contains($view, 'name="' . $name . '"'), "Debe conservarse el campo POST {$name}.");
}

$labels = [
    'Cliente' => 'gobf-fac-client-id', 'Nº de factura' => 'gobf-fac-numero-auto',
    'Proveedor' => 'gobf-fac-proveedor-id', 'Nº de factura del proveedor' => 'gobf-fac-numero',
    'Pedido ligado (opcional)' => 'gobf-fac-pedido-id', 'Condición de pago' => 'gobf-fac-condicion-pago',
    'Obra (opcional)' => 'gobf-fac-obra-id', 'Forma de pago' => 'gobf-fac-forma-pago',
    'Concepto' => 'gobf-fac-concepto', 'Base imponible (€)' => 'gobf-fac-base',
    'IVA' => 'gobf-fac-iva-pct', 'Fecha de factura' => 'gobf-fac-fecha', 'Vencimiento' => 'gobf-fac-vencimiento',
];
foreach ($labels as $text => $id) {
    $assert(str_contains($view, "\$fieldLabel('$text', '$id'"), "Debe existir etiqueta asociada al control {$id}.");
}
$assert(str_contains($view, "ui_field_classes('select', 'sm')"), 'Los selects deben usar la variante CoreForm correspondiente.');
$assert(str_contains($view, 'data-core-select data-core-select-engine="native"'), 'Los selects deben montarse mediante CoreSelect.');
$assert(substr_count($view, 'data-core-datepicker') === 2, 'Ambas fechas deben montarse mediante CoreDatepicker.');
$assert(str_contains($view, "ui_selectable_classes('segment')") && str_contains($view, 'ui_selected_attribute($dir === $dk, \'current\')'), 'El selector de dirección debe seguir el contrato CoreSelectable.');
$assert(str_contains($view, "ui_button_classes('primary', 'sm')") && str_contains($view, "ui_button_classes('secondary', 'sm')"), 'Las acciones deben consumir CoreButton.');

echo "OK gob_finanzas factura_form permission, payload, HTMX and UIX contract\n";
