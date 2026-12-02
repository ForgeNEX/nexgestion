<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · contacto_delete — elimina un contacto del historial
 * de la captación, recalcula el último contacto, audita y marca actividad.
 *
 * POST: id (cv_contactos.id), captacion_id.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? cv_fetch('cv_contactos', $id) : null;
if (!$row) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Contacto no encontrado.']);
}

$captId = (int)$row['captacion_id'];
$c      = cv_captacion($captId);
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Captación no encontrada.']);
}
if (!cv_puede_editar($c)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación la lleva ' . ((string)($c['comercial_nombre'] ?: 'otro comercial')) . '. Puedes consultarla pero no editarla.']);
}

$pdo->prepare('DELETE FROM cv_contactos WHERE id = ?')->execute([$id]);

cv_audit($captId, 'contacto', 'Contacto eliminado',
         cv_opt_label('contacto_tipo', (string)$row['tipo']) . ' · ' . cv_opt_label('contacto_resultado', (string)$row['resultado'])
         . ' (' . cv_datetime_es((string)($row['fecha'] ?: $row['created_at'])) . ')', null);

$ult = cv_ultimo_contacto($captId);
$pdo->prepare('UPDATE cv_captaciones SET ultimo_contacto_at = ?, ultimo_contacto_resultado = ? WHERE id = ?')
    ->execute([$ult ? (string)$ult['fecha'] : null, $ult ? (string)$ult['resultado'] : null, $captId]);

cv_touch($captId, 'contacto');

return cv_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Contacto eliminado del historial.']);
