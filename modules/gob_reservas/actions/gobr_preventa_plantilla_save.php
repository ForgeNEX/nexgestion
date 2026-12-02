<?php
/**
 * NEX Obras · gob_reservas — Guarda la plantilla editable del bloque
 * "Objeto de la reserva" del contrato preliminar (gob_setting_set,
 * clave gob_plantilla_contrato_preventa). Las condiciones comerciales
 * generales y el aviso legal ya se editan en gob_base (Configuración >
 * Datos de empresa): esta plantilla es la parte propia de gob_reservas,
 * con placeholders {{cliente}}, {{empresa}}, {{importe}}, {{fecha}},
 * {{proyecto}} que se sustituyen por datos reales al generar el PDF.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_reservas_action_bootstrap(__FILE__, ['gobr_preventas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$plantilla = trim((string)($_POST['plantilla'] ?? ''));
if ($plantilla === '') {
    return ['ok' => false, 'msg' => 'La plantilla no puede quedar vacía.', 'type' => 'error'];
}

try {
    gob_setting_set('gob_plantilla_contrato_preventa', $plantilla, 'reservas');
    gob_audit('crm', 'gob_settings', 0, 'plantilla_contrato_preventa');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la plantilla: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Plantilla de contrato guardada.', 'type' => 'success'];
