<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · traspaso_solicitar.
 *
 * Un comercial pide que le traspasen una captación que lleva otro
 * (BUILD_SPEC §3.1): crea la fila en cv_transferencias en estado `pendiente`
 * con el motivo, avisa al administrador y al comercial propietario y audita.
 * Un mismo comercial no puede tener dos solicitudes pendientes de la misma
 * captación.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

/** Ids de administradores a los que avisar (best effort: el core manda). */
if (!function_exists('cv_admin_user_ids')) {
    function cv_admin_user_ids(): array {
        foreach (['SELECT id FROM users WHERE is_admin = 1',
                  'SELECT id FROM users WHERE group_id = 1'] as $sql) {
            try {
                $ids = $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN);
                if ($ids) return array_map('intval', $ids);
            } catch (Throwable $e) {}
        }
        return [];
    }
}

$id = (int)($_POST['id'] ?? ($_POST['captacion_id'] ?? 0));
$c  = $id ? cv_captacion($id) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o fue eliminada.']);
}

$motivo = trim((string)($_POST['motivo'] ?? ''));
if ($motivo === '') {
    return cv_action_respond([
        'ok'     => false,
        'type'   => 'error',
        'msg'    => 'Explica por qué pides el traspaso: el administrador lo necesita para decidir.',
        'errors' => ['motivo' => 'Indica el motivo del traspaso.'],
        'old'    => $_POST,
    ]);
}

$uid   = cv_current_user_id();
$uname = cv_current_user_name();
$propId     = (int)($c['comercial_id'] ?? 0);
$propNombre = (string)($c['comercial_nombre'] ?? '');

if ($propId === $uid) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación ya es tuya: no hace falta pedir ningún traspaso.']);
}

try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM cv_transferencias
                          WHERE captacion_id = ? AND solicitante_id = ? AND estado = 'pendiente'");
    $st->execute([$id, $uid]);
    if ((int)$st->fetchColumn() > 0) {
        return cv_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'Ya tienes una solicitud de traspaso pendiente para esta captación.']);
    }
} catch (Throwable $e) {}

$ahora = cv_now();
$pdo->prepare('INSERT INTO cv_transferencias
                (captacion_id, de_usuario_id, de_usuario, a_usuario_id, a_usuario,
                 solicitante_id, solicitante, motivo, estado, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?)')
    ->execute([$id, $propId ?: null, $propNombre, $uid, $uname, $uid, $uname, $motivo, 'pendiente', $ahora]);
$transfId = (int)$pdo->lastInsertId();

cv_audit($id, 'traspaso', 'Solicitud de traspaso',
         $propNombre !== '' ? $propNombre : 'Sin asignar', $uname . ' (pendiente)', $motivo);

$link  = 'router.php?view=capt_ficha&id=' . $id;
$label = cv_captacion_label($c);
if ((int)cv_setting_get('cv_notif_traspaso', 1) === 1) {
    foreach (cv_admin_user_ids() as $adminId) {
        cv_notificar($adminId, 'info', 'Solicitud de traspaso de captación',
            $uname . ' solicita el traspaso de ' . $label
            . ($propNombre !== '' ? ' (la lleva ' . $propNombre . ')' : '') . '. Motivo: ' . $motivo, $link);
    }
    if ($propId > 0 && $propId !== $uid) {
        cv_notificar($propId, 'warning', 'Te han pedido un traspaso',
            $uname . ' ha solicitado el traspaso de tu captación ' . $label . '. Motivo: ' . $motivo, $link);
    }
}

return cv_action_respond([
    'ok'  => true,
    'msg' => 'Solicitud de traspaso enviada. El administrador la revisará y te avisará de su decisión.',
    'id'  => $transfId,
]);
