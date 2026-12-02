<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_reclamar — reclama una captación liberada.
 *
 * Cualquier comercial puede reclamar una captación que esté en estado
 * `liberada` (§3.1). Se autoasigna (comercial_id, comercial_nombre,
 * asignado_en), se limpia `liberado_en`, vuelve a su `estado_previo` (o a
 * `nueva` si no lo tenía), se audita y se avisa al comercial anterior.
 * POST: id
 */

require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$c = cv_captacion($id);
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o se ha eliminado.']);
}
if (!empty($c['archivado_en'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación está en el archivo: se recupera con «Reactivar y asignármela», no reclamándola.']);
}
$liberada = !empty($c['liberado_en']) || (string)($c['estado'] ?? '') === 'liberada';
if (!$liberada) {
    $quien = (string)($c['comercial_nombre'] ?: 'otro comercial');
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación no está liberada: la lleva ' . $quien . '. Puedes solicitar el traspaso.']);
}

$anteriorId     = (int)($c['comercial_id'] ?? 0);
$anteriorNombre = (string)($c['comercial_nombre'] ?? '');
$uid            = cv_current_user_id();
$uname          = cv_current_user_name();

$estadosVal = cv_opciones('estado', true);
$destino    = (string)($c['estado_previo'] ?? '');
if ($destino === '' || !isset($estadosVal[$destino]) || in_array($destino, ['liberada', 'archivada'], true)) {
    $destino = 'nueva';
}

try {
    $st = $pdo->prepare('UPDATE cv_captaciones
                            SET comercial_id = ?, comercial_nombre = ?, asignado_en = ?, comercial_anterior_id = ?,
                                liberado_en = NULL, estado = ?, estado_previo = NULL,
                                ultima_actividad = ?, updated_at = ?, updated_by = ?
                          WHERE id = ?');
    $st->execute([$uid, $uname, cv_now(), $anteriorId ?: null, $destino,
                  cv_now(), cv_now(), $uname, $id]);
} catch (Throwable $e) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo reclamar la captación: ' . $e->getMessage()]);
}

cv_audit($id, 'traspaso', 'Comercial asignado', $anteriorNombre !== '' ? $anteriorNombre : 'Liberada', $uname,
         'Captación reclamada tras su liberación.');
cv_audit($id, 'estado', 'Estado', 'Liberada', cv_opt_label('estado', $destino), 'Reclamada por ' . $uname . '.');
cv_touch($id);

if ($anteriorId > 0 && $anteriorId !== $uid) {
    cv_notificar($anteriorId, 'info', 'Captación reclamada por otro comercial',
        $uname . ' ha reclamado la captación ' . cv_captacion_label($c) . ', que estaba liberada.',
        'router.php?view=capt_ficha&id=' . $id);
}

return cv_action_respond([
    'ok'           => true,
    'type'         => 'success',
    'id'           => $id,
    'estado'       => $destino,
    'estado_label' => cv_opt_label('estado', $destino),
    'label'        => cv_captacion_label($c),
    'url'          => 'router.php?view=capt_ficha&id=' . $id,
    'titulo'       => 'Captación reclamada',
    'detalle'      => 'Ahora la llevas tú: vuelve al estado «' . cv_opt_label('estado', $destino)
                      . '» y deja de estar liberada. Se ha avisado al comercial que la tenía antes y queda en el historial.',
    'msg'          => 'Captación reclamada: ahora es tuya y vuelve al estado «' . cv_opt_label('estado', $destino) . '».',
]);
