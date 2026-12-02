<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · seguimiento_delete — CANCELA un seguimiento
 * pendiente. No borra la fila: la marca estado='cancelado' para que la agenda
 * y las métricas conserven la trazabilidad (mismo criterio que la auditoría
 * inmutable del módulo). Audita y marca actividad (cv_touch).
 *
 * Convención de ids del módulo: `id`/`captacion_id` es SIEMPRE la captación;
 * el subrecurso viaja como seguimiento_id.
 *
 * POST: captacion_id (o id), seguimiento_id, [motivo]
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo    = $GLOBALS['pdo'];
$captId = (int)($_POST['captacion_id'] ?? $_POST['id'] ?? 0);
$c      = $captId > 0 ? cv_captacion($captId) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Captación no encontrada.']);
}
if (!cv_puede_editar($c)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación la lleva ' . ((string)($c['comercial_nombre'] ?: 'otro comercial')) . '. Puedes consultarla pero no editarla.']);
}

$segId = (int)($_POST['seguimiento_id'] ?? 0);
// Consulta directa: cv_fetch() lleva whitelist de tablas y (a fecha de la
// ola 1) no incluye cv_seguimientos — devolvería null para filas válidas.
$seg = null;
if ($segId > 0) {
    try {
        $st = $pdo->prepare('SELECT * FROM cv_seguimientos WHERE id = ?');
        $st->execute([$segId]);
        $seg = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) { $seg = null; }
}
if (!$seg || (int)$seg['captacion_id'] !== $captId) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El seguimiento no pertenece a esta captación.']);
}
if ((string)$seg['estado'] !== 'pendiente') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese seguimiento ya no está pendiente.']);
}

$motivo = mb_substr(trim((string)($_POST['motivo'] ?? '')), 0, 255);
try {
    $pdo->prepare("UPDATE cv_seguimientos SET estado = 'cancelado', resultado = ?, completado_en = ?, completado_por = ?, updated_at = ? WHERE id = ?")
        ->execute([$motivo !== '' ? $motivo : (string)($seg['resultado'] ?? ''), cv_now(), cv_current_user_name(), cv_now(), $segId]);
} catch (Throwable $e) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo cancelar el seguimiento: ' . $e->getMessage()]);
}

cv_audit($captId, 'seguimiento', 'Seguimiento cancelado', (string)($seg['motivo'] ?? ''),
         $motivo !== '' ? $motivo : 'Cancelado por ' . cv_current_user_name());
cv_touch($captId, 'seguimiento');

return cv_action_respond(['ok' => true, 'type' => 'success', 'seguimiento_id' => $segId,
    'msg' => 'Seguimiento cancelado. Se conserva en el historial de la agenda.']);
