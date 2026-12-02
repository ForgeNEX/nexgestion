<?php
/**
 * NEX Obras · gob_seguimientos — Guarda el umbral de días (gob_pipeline_dias_estancado)
 * que marca una oportunidad como «estancada» (borde ámbar de la card + listado
 * de revisión bajo demanda). Parámetro real de Configuración vía gob_setting_set,
 * editable desde el propio modal de estancadas del Pipeline.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$dias = (int)($_POST['dias'] ?? 0);
if ($dias < 1 || $dias > 365) {
    return gob_action_respond(['ok' => false, 'msg' => 'El umbral debe estar entre 1 y 365 días.', 'type' => 'error', 'errors' => ['dias' => 'Indica un número de días entre 1 y 365.']]);
}

try {
    gob_setting_set('gob_pipeline_dias_estancado', (string)$dias, 'gob_seguimientos');
    gob_audit('crm', 'gob_settings', 0, 'editar', 'gob_pipeline_dias_estancado', null, $dias);
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'No se pudo guardar el umbral: ' . $e->getMessage(), 'type' => 'error']);
}

return gob_action_respond(['ok' => true, 'msg' => 'Umbral de estancamiento actualizado a ' . $dias . ' días.', 'type' => 'success', 'dias' => $dias]);
