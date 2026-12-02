<?php

declare(strict_types=1);

/** Focal contract for purchase-order detail UI integration. */

$source = (string) file_get_contents(__DIR__ . '/../views/pedido_detalle.php');
$failures = [];
if (preg_match('/\b(?:bg|text|border)-(?:slate|gray|indigo|violet|rose|emerald|amber|red)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source)) {
    $failures[] = 'La vista conserva colores físicos fuera de tokens o roles semánticos.';
}

foreach ([
    "go_require('ver')",
    "ui_button_classes('primary', 'sm')",
    "ui_button_classes('secondary', 'sm')",
    "ui_button_classes('danger', 'sm', true)",
    "ui_field_classes('select', 'sm')",
    'ui_badge_classes($tone, \'soft\', \'sm\')',
    'data-ds-accent="warning"',
    'data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"',
    'role="dialog" aria-modal="true" aria-labelledby="go-lin-modal-title"',
    'data-core-pines-modal-close="1"',
    'aria-haspopup="dialog" aria-controls="go-lin-modal"',
    "window.CorePines.openModal(modal, { initialFocus: '[name=\"material_id\"]' })",
    "window.CorePines.closeModal('go-lin-modal')",
    "goPost('router.php?view=obras_pedido_detalle&action=ped_linea_save'",
    "goPost('router.php?view=obras_pedido_detalle&action=ped_linea_delete'",
    "goPost('router.php?view=obras_pedidos&action=ped_estado'",
    "htmx.ajax('GET', 'router.php?view=obras_pedido_detalle&id=' + pid",
    'new FormData(f)',
    'data-err="descripcion"',
    'goConfirm(msg, function ()',
    'goConfirm(\'Se eliminará la línea y se recalculará el importe del pedido.\'',
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Se perdió el contrato o comportamiento: ' . $contract;
    }
}

if (substr_count($source, 'data-core-pines-modal-root="1"') !== 1) {
    $failures[] = 'La vista debe declarar un modal CorePines para editar las líneas.';
}
if (str_contains($source, "document.getElementById('go-lin-modal').classList")) {
    $failures[] = 'El ciclo de vida del modal debe pertenecer a CorePines.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "OK: pedido detalle usa primitivas Theme V2/CorePines y conserva rutas y acciones.\n");
