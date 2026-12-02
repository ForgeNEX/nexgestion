<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · foto_categoria — cambia una foto de categoría
 * (cv_opciones lista 'foto_categoria': exterior, interior, motor,
 * cuentakilómetros, daños, documentación…). Audita y marca actividad.
 *
 * POST: id (cv_fotos.id), categoria.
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

$categoria = trim((string)($_POST['categoria'] ?? ''));
if ($categoria === '' || !isset(cv_opciones('foto_categoria', true)[$categoria])) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La categoría de foto no es válida.']);
}

$anterior = (string)($row['categoria'] ?? '');
if ($anterior === $categoria) {
    return cv_action_respond(['ok' => true, 'type' => 'info', 'msg' => 'La foto ya estaba en esa categoría.']);
}

$pdo->prepare('UPDATE cv_fotos SET categoria = ? WHERE id = ?')->execute([$categoria, $id]);

cv_audit($captId, 'foto', 'Categoría de «' . (string)($row['filename'] ?? '') . '»',
         cv_opt_label('foto_categoria', $anterior), cv_opt_label('foto_categoria', $categoria));
cv_touch($captId, 'foto');

return cv_action_respond(['ok' => true, 'type' => 'success',
    'msg' => 'Foto movida a ' . cv_opt_label('foto_categoria', $categoria) . '.']);
