<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · foto_principal — marca una foto como principal
 * (la portada de la ficha, el kanban y los listados). Solo puede haber una por
 * captación. Audita y marca actividad (cv_touch).
 *
 * POST: id (cv_fotos.id).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? cv_fetch('cv_fotos', $id) : null;
if (!$row) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Foto no encontrada.']);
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

$anterior = null;
$st = $pdo->prepare('SELECT filename FROM cv_fotos WHERE captacion_id = ? AND es_principal = 1 LIMIT 1');
$st->execute([$captId]);
$anterior = $st->fetchColumn() ?: null;

$pdo->prepare('UPDATE cv_fotos SET es_principal = 0 WHERE captacion_id = ?')->execute([$captId]);
$pdo->prepare('UPDATE cv_fotos SET es_principal = 1 WHERE id = ?')->execute([$id]);

cv_audit($captId, 'foto', 'Foto principal', $anterior !== null ? (string)$anterior : null, (string)($row['filename'] ?? ''));
cv_touch($captId, 'foto');

return cv_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Foto marcada como principal.']);
