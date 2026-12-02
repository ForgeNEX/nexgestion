<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · doc_delete — elimina un documento de la captación
 * (fila de cv_documentos y su fichero del servidor). Audita y marca actividad.
 *
 * Si la fila era la única del ítem del checklist, el ítem vuelve a quedar
 * pendiente (se borra su marca junto con el adjunto).
 *
 * POST: id (cv_documentos.id).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? cv_fetch('cv_documentos', $id) : null;
if (!$row) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Documento no encontrado.']);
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

// Fichero del servidor (si lo tenía): ruta validada, nunca un path arbitrario.
$rel = (string)($row['path'] ?? '');
if ($rel !== '') {
    $abs = cv_documento_path($rel);
    if ($abs !== null && is_file($abs)) @unlink($abs);
}

$pdo->prepare('DELETE FROM cv_documentos WHERE id = ?')->execute([$id]);

$nombre = (string)($row['nombre'] ?: $row['filename'] ?: 'documento');
cv_audit($captId, 'documento', $nombre, (string)($row['filename'] ?? ''), 'Documento eliminado');
cv_touch($captId, 'documento');

$prog = cv_doc_progreso($captId);

return cv_action_respond([
    'ok' => true, 'type' => 'success', 'pct' => (int)$prog['pct'],
    'msg' => 'Documento «' . $nombre . '» eliminado.',
]);
