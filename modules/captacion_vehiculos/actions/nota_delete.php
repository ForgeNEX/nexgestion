<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · nota_delete — elimina una nota interna (cv_notas).
 * Audita y marca actividad (cv_touch).
 *
 * POST: id (cv_notas.id).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? cv_fetch('cv_notas', $id) : null;
if (!$row) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Nota no encontrada.']);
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

$texto   = (string)$row['texto'];
$resumen = mb_strlen($texto) > 90 ? mb_substr($texto, 0, 90) . '…' : $texto;

$pdo->prepare('DELETE FROM cv_notas WHERE id = ?')->execute([$id]);
cv_audit($captId, 'nota', 'Nota eliminada', $resumen, null);
cv_touch($captId, 'nota');

return cv_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Nota eliminada.']);
