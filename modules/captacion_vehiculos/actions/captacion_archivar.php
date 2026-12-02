<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_archivar — archivado MANUAL (§3.3).
 *
 * Exige motivo. Guarda el estado previo para poder reactivarla después, sella
 * archivado_en / archivado_tipo='manual' / archivado_motivo, audita el cambio y
 * avisa al comercial que la llevaba si no es él quien archiva.
 * POST: id, motivo
 */

require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

// Motivos rápidos del panel (claves) → texto legible. Cualquier otro valor se
// guarda tal cual: la ficha permite escribir el motivo a mano.
$motivosRapidos = [
    'sin_interes'     => 'El propietario ya no está interesado',
    'no_localizable'  => 'No se consigue contactar con el propietario',
    'fuera_de_perfil' => 'No encaja con el perfil de compra',
    'duplicada'       => 'Captación duplicada',
    'otro'            => 'Otro motivo',
];
$motivoRaw = trim((string)($_POST['motivo'] ?? ''));
$motivo    = $motivosRapidos[$motivoRaw] ?? $motivoRaw;

if ($motivo === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Indica el motivo por el que archivas la captación.',
        'errors' => ['motivo' => 'El motivo es obligatorio.']]);
}

$c = cv_captacion($id);
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o se ha eliminado.']);
}
if (!empty($c['archivado_en']) || (string)($c['estado'] ?? '') === 'archivada') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esta captación ya está en el archivo.']);
}
if (!cv_puede_editar($c)) {
    $quien = (string)($c['comercial_nombre'] ?: 'otro comercial');
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No puedes archivarla: la lleva ' . $quien . ' desde ' . cv_date_es($c['asignado_en'] ?: $c['created_at']) . '.']);
}

$estadoPrevio = (string)($c['estado'] ?? 'nueva');

try {
    $st = $pdo->prepare('UPDATE cv_captaciones
                            SET estado = ?, estado_previo = ?, archivado_en = ?, archivado_tipo = ?,
                                archivado_motivo = ?, updated_at = ?, updated_by = ?
                          WHERE id = ?');
    $st->execute(['archivada', $estadoPrevio, cv_now(), 'manual', $motivo, cv_now(), cv_current_user_name(), $id]);
} catch (Throwable $e) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo archivar la captación: ' . $e->getMessage()]);
}

cv_audit($id, 'archivo', 'Archivado manual', cv_opt_label('estado', $estadoPrevio), 'Archivada', $motivo);

$comercialId = (int)($c['comercial_id'] ?? 0);
if ($comercialId > 0 && $comercialId !== cv_current_user_id()) {
    cv_notificar($comercialId, 'warning', 'Captación archivada',
        cv_current_user_name() . ' ha archivado tu captación ' . cv_captacion_label($c) . '. Motivo: ' . $motivo,
        'router.php?view=capt_ficha&id=' . $id);
}

return cv_action_respond([
    'ok'     => true,
    'type'   => 'success',
    'id'     => $id,
    'estado' => 'archivada',
    'msg'    => 'Captación archivada. La encontrarás en el archivo y puedes reactivarla cuando quieras.',
]);
