<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_delete — baja lógica de una captación.
 *
 * Solo administrador (§3.1). Nunca borra la fila: sella `deleted_at` (§1.12) y
 * el historial de cv_auditoria se conserva íntegro. Todos los listados filtran
 * `deleted_at IS NULL`, así que desaparece de la interfaz al instante — por eso la
 * respuesta explica que se ha quitado de las listas y que se puede deshacer con
 * `captacion_restaurar`.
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
        'msg' => 'Solo un administrador puede eliminar captaciones.']);
}

$c = cv_captacion($id);
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o ya se había eliminado.']);
}

$motivo = trim((string)($_POST['motivo'] ?? ''));

try {
    $st = $pdo->prepare('UPDATE cv_captaciones SET deleted_at = ?, updated_at = ?, updated_by = ? WHERE id = ?');
    $st->execute([cv_now(), cv_now(), cv_current_user_name(), $id]);
} catch (Throwable $e) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo eliminar la captación: ' . $e->getMessage()]);
}

cv_audit($id, 'campo', 'Eliminación', cv_captacion_label($c), 'Eliminada (baja lógica)',
         $motivo !== '' ? $motivo : 'Eliminada por ' . cv_current_user_name() . ' desde el panel de captaciones.');

// Aviso al comercial que la llevaba, salvo que sea él mismo quien la elimina.
$comercialId = (int)($c['comercial_id'] ?? 0);
if ($comercialId > 0 && $comercialId !== cv_current_user_id()) {
    cv_notificar($comercialId, 'warning', 'Captación eliminada',
        'Se ha eliminado la captación ' . cv_captacion_label($c) . '.', 'router.php?view=capt_panel');
}

return cv_action_respond([
    'ok'               => true,
    'type'             => 'success',
    'id'               => $id,
    'label'            => cv_captacion_label($c),
    'url'              => 'router.php?view=capt_ficha&id=' . $id,
    'puede_restaurar'  => true,   // el que la ha eliminado es administrador: puede deshacerlo
    'titulo'           => 'Captación eliminada',
    'detalle'          => 'Se ha quitado de todas las listas, pero no se ha borrado de verdad: su historial se conserva '
                          . 'íntegro, queda registrado que la ha eliminado ' . cv_current_user_name()
                          . ' y un administrador puede recuperarla.',
    'msg'              => 'Captación eliminada: se ha quitado de las listas. Se puede recuperar y queda auditado quién la eliminó.',
]);
