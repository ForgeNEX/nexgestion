<?php

declare(strict_types=1);

/** Focal contract for the presupuesto detail's core UI primitives and Theme V2 skin. */

$source = (string) file_get_contents(__DIR__ . '/../views/presupuesto_detalle.php');
$failures = [];
if (preg_match('/\b(?:bg|text|border)-(?:slate|gray|indigo|violet|rose|emerald)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source)) {
    $failures[] = 'La vista conserva colores Tailwind físicos fuera de los datos del catálogo.';
}

foreach ([
    "go_require('ver')",
    "ui_button_classes('primary', 'sm')",
    "ui_button_classes('secondary', 'sm')",
    'data-ds-accent="primary" data-ds-accent-role="value"',
    'data-ds-accent="<?= $desv[\'pct\'] > 0 ? \'danger\' : \'success\' ?>" data-ds-accent-role="value"',
    'go_badge($estados, $pre[\'estado\'])',
    "ui_selectable_classes('row')",
    's($actUrl(\'pre_consolidar\'))',
    'hx-target="#main-content" hx-swap="innerHTML"',
    'hx-boost="false" target="_blank"',
    'onclick="goPreDet.enviar()"',
    'onclick="goPreDet.aceptar()"',
    'onclick="goPreDet.duplicar()"',
    'go_btn(\'router.php?view=obras_presupuesto_form&id=\' . $id, \'pencil\', \'Editar\', \'secondary\')',
    'id="go-modal-cap" x-data="{}" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"',
    'id="go-modal-part" x-data="{}" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide"',
    'id="go-modal-compare" x-data="{}" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"',
    'id="go-modal-sim" x-data="{}" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"',
    'window.CorePines.openModal(\'go-modal-cap\', { initialFocus: \'[name="codigo"]\' })',
    'window.CorePines.openModal(\'go-modal-part\', { initialFocus: \'[name="descripcion"]\' })',
    'window.CorePines.openModal(\'go-modal-compare\', { initialFocus: \'#go-modal-compare-close\' })',
    'window.CorePines.openModal(\'go-modal-sim\', { initialFocus: \'#go-pre-sim-cantidad\' })',
    'data-core-pines-modal-dialog="1"',
    'data-core-pines-modal-close="1"',
    'hx-post="<?= s($actUrl(\'pre_capitulo_save\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?= s($actUrl(\'pre_partida_save\')) ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'x-model="part.descripcion"',
    'x-model="sim.cantidad" @input="runSim()"',
    'goPreDet.comparar(',
    'goPreDet.simular(',
    'data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="badge"',
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Se perdió el contrato o comportamiento de presupuesto detalle: ' . $contract;
    }
}

foreach (['capOpen', 'partOpen', 'cmpOpen', 'simOpen'] as $overlayState) {
    if (str_contains($source, $overlayState)) {
        $failures[] = 'El estado del overlay debe pertenecer a CorePines, no a Alpine: ' . $overlayState;
    }
}
if (substr_count($source, 'data-core-pines-modal-root="1"') !== 4) {
    $failures[] = 'Los cuatro overlays del detalle deben delegar su ciclo de vida en CorePines.';
}
if (substr_count($source, 'x-data="{}" data-core-pines-modal-root="1"') !== 4) {
    $failures[] = 'Cada nodo portaleado debe conservar un stack Alpine propio e heredado.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "OK: Theme V2, acciones y comportamiento Alpine conservan su contrato.\n");
