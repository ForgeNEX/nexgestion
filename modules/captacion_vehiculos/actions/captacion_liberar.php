<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_liberar — libera una captación (§3.1).
 *
 * Solo administrador. La captación pasa al estado `liberada`, se sella
 * `liberado_en` y se guarda el estado previo para que quien la reclame la
 * recupere donde estaba. Deja de pertenecer a su comercial: cualquiera puede
 * reclamarla con captacion_reclamar.
 *
 * La respuesta lleva TODO lo que el panel necesita para explicar el resultado
 * sin que el usuario tenga que adivinar nada (la fila sale de la lista filtrada
 * en cuanto cambia de estado): texto explicativo, estado al que volverá quien la
 * reclame, comercial que la llevaba y URL de la ficha.
 * POST: id, [motivo]
 */

require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_panel.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede liberar una captación.']);
}

$c = cv_captacion($id);
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o se ha eliminado.']);
}
if (!empty($c['liberado_en']) || (string)($c['estado'] ?? '') === 'liberada') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esta captación ya está liberada.']);
}
if (!empty($c['archivado_en'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación está en el archivo: reactívala antes de liberarla.']);
}

$estadoPrevio = (string)($c['estado'] ?? 'nueva');
$motivo       = trim((string)($_POST['motivo'] ?? '')) ?: 'Liberada por el administrador desde el panel de captaciones.';
$comercialId  = (int)($c['comercial_id'] ?? 0);

try {
    $st = $pdo->prepare('UPDATE cv_captaciones
                            SET estado = ?, estado_previo = ?, liberado_en = ?, updated_at = ?, updated_by = ?
                          WHERE id = ?');
    $st->execute(['liberada', $estadoPrevio, cv_now(), cv_now(), cv_current_user_name(), $id]);
} catch (Throwable $e) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo liberar la captación: ' . $e->getMessage()]);
}

cv_audit($id, 'traspaso', 'Liberación', cv_opt_label('estado', $estadoPrevio), 'Liberada', $motivo);
cv_touch($id);

if ($comercialId > 0 && $comercialId !== cv_current_user_id()) {
    cv_notificar($comercialId, 'warning', 'Captación liberada',
        'El administrador ha liberado la captación ' . cv_captacion_label($c) . ': ya no está asignada a ti y cualquier comercial puede reclamarla.',
        'router.php?view=capt_ficha&id=' . $id);
}

$previoLabel = cv_opt_label('estado', $estadoPrevio);
$quien       = trim((string)($c['comercial_nombre'] ?? ''));

return cv_action_respond([
    'ok'                 => true,
    'type'               => 'success',
    'id'                 => $id,
    'estado'             => 'liberada',
    'estado_previo'      => $estadoPrevio,
    'estado_previo_label'=> $previoLabel,
    'comercial_anterior' => $quien,
    'label'              => cv_captacion_label($c),
    'url'                => 'router.php?view=capt_ficha&id=' . $id,
    'titulo'             => 'Liberada: ya no la lleva nadie',
    'detalle'            => 'La captación ha dejado de pertenecer a '
                            . ($quien !== '' ? $quien : 'su comercial')
                            . ' y ha pasado al estado «Liberada». Cualquier comercial puede reclamarla y, al hacerlo, volverá al estado «'
                            . $previoLabel . '». La liberación queda registrada en el historial.',
    'msg'                => 'Liberada: ya no la lleva nadie. Cualquier comercial puede reclamarla y volverá al estado «'
                            . $previoLabel . '».',
]);
