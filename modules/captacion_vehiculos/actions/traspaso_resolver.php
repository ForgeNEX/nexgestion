<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · traspaso_resolver — SOLO administrador.
 *
 * Resuelve una solicitud de cv_transferencias (BUILD_SPEC §3.1):
 *  - `aprobar`  → reasigna la captación al solicitante (comercial_id,
 *                 comercial_nombre, asignado_en) guardando el comercial
 *                 anterior en comercial_anterior_id;
 *  - `rechazar` → cierra la solicitud sin tocar la propiedad del registro.
 * En ambos casos exige motivo, avisa a los DOS comerciales y audita con
 * tipo `traspaso`.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo el administrador puede aprobar o rechazar traspasos de captaciones.']);
}

$transfId = (int)($_POST['id'] ?? ($_POST['transferencia_id'] ?? 0));
$t = $transfId ? cv_fetch('cv_transferencias', $transfId) : null;
if (!$t) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La solicitud de traspaso no existe.']);
}
if ((string)$t['estado'] !== 'pendiente') {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta solicitud ya está resuelta (' . (string)$t['estado'] . ').']);
}

$decision = (string)($_POST['decision'] ?? ($_POST['resolucion'] ?? ''));
if (!in_array($decision, ['aprobar', 'rechazar'], true)) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Indica si apruebas o rechazas el traspaso.']);
}

$motivo = trim((string)($_POST['motivo'] ?? ''));
if ($motivo === '') {
    return cv_action_respond([
        'ok'     => false,
        'type'   => 'error',
        'msg'    => 'Escribe el motivo de la decisión: queda en el historial de la captación.',
        'errors' => ['motivo' => 'Indica el motivo de la decisión.'],
        'old'    => $_POST,
    ]);
}

$captacionId = (int)$t['captacion_id'];
$c = cv_captacion($captacionId);
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación de la solicitud ya no existe.']);
}

$ahora   = cv_now();
$admin   = cv_current_user_name();
$deId     = (int)($t['de_usuario_id'] ?? 0) ?: (int)($c['comercial_id'] ?? 0);
$deNombre = (string)($t['de_usuario'] ?? '') !== '' ? (string)$t['de_usuario'] : (string)($c['comercial_nombre'] ?? '');
$aId      = (int)($t['a_usuario_id'] ?? 0) ?: (int)($t['solicitante_id'] ?? 0);
$aNombre  = (string)($t['a_usuario'] ?? '') !== '' ? (string)$t['a_usuario'] : (string)($t['solicitante'] ?? '');
if ($aNombre === '' && $aId > 0) $aNombre = cv_user_name($aId);

$estadoNuevo = $decision === 'aprobar' ? 'aprobada' : 'rechazada';
$pdo->prepare('UPDATE cv_transferencias SET estado = ?, resuelto_por = ?, resuelto_en = ? WHERE id = ?')
    ->execute([$estadoNuevo, $admin, $ahora, $transfId]);

$label = cv_captacion_label($c);
$link  = 'router.php?view=capt_ficha&id=' . $captacionId;

if ($decision === 'aprobar') {
    if ($aId <= 0) {
        return cv_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'La solicitud no indica a qué comercial hay que traspasar la captación.']);
    }
    $pdo->prepare('UPDATE cv_captaciones
                      SET comercial_id = ?, comercial_nombre = ?, asignado_en = ?, comercial_anterior_id = ?,
                          liberado_en = NULL, ultima_actividad = ?, updated_at = ?, updated_by = ?
                    WHERE id = ?')
        ->execute([$aId, $aNombre, $ahora, $deId ?: null, $ahora, $ahora, $admin, $captacionId]);

    cv_audit($captacionId, 'traspaso', 'Traspaso aprobado',
             $deNombre !== '' ? $deNombre : 'Sin asignar', $aNombre,
             'Aprobado por ' . $admin . '. ' . $motivo);

    if ((int)cv_setting_get('cv_notif_traspaso', 1) === 1) {
        if ($aId > 0) {
            cv_notificar($aId, 'success', 'Traspaso aprobado',
                'La captación ' . $label . ' ya es tuya. Motivo: ' . $motivo, $link);
        }
        if ($deId > 0 && $deId !== $aId) {
            cv_notificar($deId, 'warning', 'Traspaso de tu captación',
                'La captación ' . $label . ' ha pasado a ' . $aNombre . ' por decisión del administrador. Motivo: ' . $motivo, $link);
        }
    }

    return cv_action_respond([
        'ok'  => true,
        'msg' => 'Traspaso aprobado: la captación ' . $label . ' pasa a ' . $aNombre . '.',
    ]);
}

cv_audit($captacionId, 'traspaso', 'Traspaso rechazado',
         $aNombre !== '' ? 'Solicitado por ' . $aNombre : 'Solicitud', 'Rechazado',
         'Rechazado por ' . $admin . '. ' . $motivo);

if ((int)cv_setting_get('cv_notif_traspaso', 1) === 1) {
    if ($aId > 0) {
        cv_notificar($aId, 'error', 'Traspaso rechazado',
            'Tu solicitud de traspaso de ' . $label . ' ha sido rechazada. Motivo: ' . $motivo, $link);
    }
    if ($deId > 0 && $deId !== $aId) {
        cv_notificar($deId, 'info', 'Traspaso rechazado',
            'La solicitud de traspaso de tu captación ' . $label . ' ha sido rechazada. Sigue siendo tuya.', $link);
    }
}

return cv_action_respond([
    'ok'  => true,
    'msg' => 'Traspaso rechazado. La captación sigue con ' . ($deNombre !== '' ? $deNombre : 'su comercial actual') . '.',
]);
