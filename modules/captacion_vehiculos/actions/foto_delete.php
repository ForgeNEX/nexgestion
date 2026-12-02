<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · foto_delete — elimina una foto de la galería y su
 * fichero del servidor. Si era la principal, la siguiente foto de la captación
 * pasa a serlo (la ficha nunca se queda sin portada teniendo fotos).
 * Audita y marca actividad (cv_touch).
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

$rel = (string)($row['path'] ?? '');
if ($rel !== '') {
    $abs = cv_storage_path($rel);
    if ($abs !== null && is_file($abs)) @unlink($abs);
}

$pdo->prepare('DELETE FROM cv_fotos WHERE id = ?')->execute([$id]);

// La galería no puede quedarse sin foto principal si aún tiene fotos.
if ((int)$row['es_principal'] === 1) {
    $st = $pdo->prepare('SELECT id FROM cv_fotos WHERE captacion_id = ? ORDER BY orden, id LIMIT 1');
    $st->execute([$captId]);
    $siguiente = (int)($st->fetchColumn() ?: 0);
    if ($siguiente > 0) {
        $pdo->prepare('UPDATE cv_fotos SET es_principal = 1 WHERE id = ?')->execute([$siguiente]);
    }
}

cv_audit($captId, 'foto', cv_opt_label('foto_categoria', (string)($row['categoria'] ?? '')),
         (string)($row['filename'] ?? ''), 'Foto eliminada');
cv_touch($captId, 'foto');

return cv_action_respond(['ok' => true, 'type' => 'success',
    'msg' => 'Foto «' . (string)($row['filename'] ?: 'sin nombre') . '» eliminada.']);
