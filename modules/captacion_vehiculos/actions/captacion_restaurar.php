<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_restaurar — deshace una eliminación.
 *
 * El borrado de captaciones es SIEMPRE baja lógica (§1.12): `captacion_delete`
 * sella `deleted_at` y la fila sigue entera en la base de datos. Esta acción es
 * el camino de vuelta: limpia `deleted_at` y la captación reaparece en los
 * listados exactamente como estaba (mismo estado, mismo comercial, mismo
 * historial). No revive nada más ni toca `ultima_actividad`: restaurar no es
 * actividad comercial sobre la captación, así que su contador de inactividad
 * sigue donde lo dejó — igual que hace el borrado, que tampoco llama a cv_touch.
 *
 * Solo administrador, como el borrado, y todo queda en cv_auditoria.
 * POST: id, [motivo]
 */

require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_panel.eliminar', 'capt_panel.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede recuperar una captación eliminada.']);
}

// cv_captacion(..., true) incluye las borradas: es justo lo que hay que leer.
$c = cv_captacion($id, true);
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe.']);
}
if (empty($c['deleted_at'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación no está eliminada: sigue en las listas.']);
}

$motivo = trim((string)($_POST['motivo'] ?? ''));

try {
    $st = $pdo->prepare('UPDATE cv_captaciones SET deleted_at = NULL, updated_at = ?, updated_by = ? WHERE id = ?');
    $st->execute([cv_now(), cv_current_user_name(), $id]);
} catch (Throwable $e) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se pudo recuperar la captación: ' . $e->getMessage()]);
}

cv_audit($id, 'campo', 'Recuperación', 'Eliminada (baja lógica)', cv_captacion_label($c),
         $motivo !== '' ? $motivo : 'Eliminación deshecha por ' . cv_current_user_name() . ' desde el panel de captaciones.');

// Aviso al comercial que la llevaba, salvo que sea él mismo quien la recupera.
$comercialId = (int)($c['comercial_id'] ?? 0);
if ($comercialId > 0 && $comercialId !== cv_current_user_id()) {
    cv_notificar($comercialId, 'info', 'Captación recuperada',
        'Se ha deshecho la eliminación de la captación ' . cv_captacion_label($c) . ': vuelve a estar en tus listados.',
        'router.php?view=capt_ficha&id=' . $id);
}

return cv_action_respond([
    'ok'      => true,
    'type'    => 'success',
    'id'      => $id,
    'estado'  => (string)($c['estado'] ?? ''),
    'label'   => cv_captacion_label($c),
    'url'     => 'router.php?view=capt_ficha&id=' . $id,
    'titulo'  => 'Eliminación deshecha',
    'detalle' => 'La captación vuelve a estar en las listas con su estado y su comercial de siempre. '
                 . 'La recuperación queda registrada en el historial.',
    'msg'     => 'Captación recuperada: vuelve a las listas tal y como estaba.',
]);
