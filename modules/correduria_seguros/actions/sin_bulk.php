<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_siniestros.bulk'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * SINIESTROS · acciones en bloque: op=status|priority sobre ids[].
 * El cierre masivo (resuelto/denegado) fija settled_at y deja gestión de
 * timeline en cada expediente.
 */
require_once __DIR__ . '/../includes/mod_siniestros.php';

cs_require('bulk');
$op  = (string)($_POST['op'] ?? '');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
if (!$ids) return ['ok' => false, 'msg' => 'No hay siniestros seleccionados.', 'type' => 'error'];
$in = implode(',', $ids);

switch ($op) {
    case 'status':
        $status = (string)($_POST['status'] ?? '');
        if (!isset(cs_claim_statuses()[$status])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
        $isClosing = in_array($status, ['resuelto', 'denegado'], true);
        $extra = $isClosing ? ", settled_at = CURRENT_TIMESTAMP" : '';
        $pdo->exec("UPDATE cs_siniestros SET status = " . $pdo->quote($status) . "{$extra}, updated_at = CURRENT_TIMESTAMP
                    WHERE id IN ({$in}) AND deleted_at IS NULL");
        $label = cs_claim_statuses()[$status]['label'];
        foreach ($ids as $sid) {
            cs_audit('siniestros', $sid, 'cambiar_estado', 'status', null, $status);
            cs_sin_gestion($sid, $isClosing ? 'resolucion' : 'estado_cambio', 'Cambio de estado en bloque → «' . $label . '».');
        }
        return ['ok' => true, 'msg' => count($ids) . ' siniestro(s) cambiados a «' . $label . '».'];

    case 'priority':
        $priority = (string)($_POST['priority'] ?? '');
        if (!isset(cs_priorities()[$priority])) return ['ok' => false, 'msg' => 'Prioridad no válida.', 'type' => 'error'];
        $pdo->exec("UPDATE cs_siniestros SET priority = " . $pdo->quote($priority) . ", updated_at = CURRENT_TIMESTAMP
                    WHERE id IN ({$in}) AND deleted_at IS NULL");
        foreach ($ids as $sid) cs_audit('siniestros', $sid, 'editar', 'priority', null, $priority);
        return ['ok' => true, 'msg' => count($ids) . ' siniestro(s) con prioridad «' . cs_priorities()[$priority]['label'] . '».'];
}
return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
