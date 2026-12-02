<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_asignar — SOLO administrador.
 *
 * Reasignación directa de una captación a otro comercial (BUILD_SPEC §3.1),
 * sin pasar por una solicitud de traspaso. El motivo es obligatorio, se avisa a
 * los dos comerciales (el que la pierde y el que la recibe) y queda auditado
 * con tipo `traspaso`.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo el administrador puede reasignar una captación a otro comercial.']);
}

$id = (int)($_POST['id'] ?? ($_POST['captacion_id'] ?? 0));
$c  = $id ? cv_captacion($id) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o fue eliminada.']);
}

$nuevoId = (int)($_POST['comercial_id'] ?? 0);
if ($nuevoId <= 0) {
    return cv_action_respond([
        'ok'     => false, 'type' => 'error',
        'msg'    => 'Elige el comercial al que quieres asignar la captación.',
        'errors' => ['comercial_id' => 'Selecciona un comercial.'],
        'old'    => $_POST,
    ]);
}

$motivo = trim((string)($_POST['motivo'] ?? ''));
if ($motivo === '') {
    return cv_action_respond([
        'ok'     => false, 'type' => 'error',
        'msg'    => 'El motivo de la reasignación es obligatorio: queda en el historial de la captación.',
        'errors' => ['motivo' => 'Indica el motivo de la reasignación.'],
        'old'    => $_POST,
    ]);
}

$anteriorId     = (int)($c['comercial_id'] ?? 0);
$anteriorNombre = (string)($c['comercial_nombre'] ?? '');
if ($anteriorId === $nuevoId) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La captación ya está asignada a ese comercial.']);
}

$nuevoNombre = cv_user_name($nuevoId);
$ahora = cv_now();
$admin = cv_current_user_name();

$pdo->prepare('UPDATE cv_captaciones
                  SET comercial_id = ?, comercial_nombre = ?, asignado_en = ?, comercial_anterior_id = ?,
                      liberado_en = NULL, ultima_actividad = ?, updated_at = ?, updated_by = ?
                WHERE id = ?')
    ->execute([$nuevoId, $nuevoNombre, $ahora, $anteriorId ?: null, $ahora, $ahora, $admin, $id]);

// Las solicitudes de traspaso pendientes de esta captación pierden sentido.
try {
    $pdo->prepare("UPDATE cv_transferencias SET estado = 'rechazada', resuelto_por = ?, resuelto_en = ?
                    WHERE captacion_id = ? AND estado = 'pendiente'")
        ->execute([$admin, $ahora, $id]);
} catch (Throwable $e) {}

cv_audit($id, 'traspaso', 'Reasignación directa',
         $anteriorNombre !== '' ? $anteriorNombre : 'Sin asignar', $nuevoNombre,
         'Reasignada por ' . $admin . '. ' . $motivo);

$label = cv_captacion_label($c);
$link  = 'router.php?view=capt_ficha&id=' . $id;
if ((int)cv_setting_get('cv_notif_traspaso', 1) === 1) {
    cv_notificar($nuevoId, 'success', 'Nueva captación asignada',
        'El administrador te ha asignado la captación ' . $label . '. Motivo: ' . $motivo, $link);
    if ($anteriorId > 0 && $anteriorId !== $nuevoId) {
        cv_notificar($anteriorId, 'warning', 'Captación reasignada',
            'Tu captación ' . $label . ' ha pasado a ' . $nuevoNombre . ' por decisión del administrador. Motivo: ' . $motivo, $link);
    }
}

return cv_action_respond([
    'ok'  => true,
    'msg' => 'Captación asignada a ' . $nuevoNombre . '.',
]);
