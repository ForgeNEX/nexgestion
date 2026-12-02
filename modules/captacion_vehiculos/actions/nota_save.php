<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · nota_save — alta y edición de notas internas
 * (cv_notas) de una captación. Audita y marca actividad (cv_touch).
 *
 * POST: captacion_id, [id], texto.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo    = $GLOBALS['pdo'];
$captId = (int)($_POST['captacion_id'] ?? 0);
$c      = $captId > 0 ? cv_captacion($captId) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Captación no encontrada.']);
}
if (!cv_puede_editar($c)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación la lleva ' . ((string)($c['comercial_nombre'] ?: 'otro comercial')) . '. Puedes consultarla pero no editarla.']);
}

$id    = (int)($_POST['id'] ?? 0);
$texto = trim((string)($_POST['texto'] ?? ''));
if ($texto === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'errors' => ['texto' => 'Escribe el contenido de la nota.'], 'old' => $_POST,
        'msg' => 'Escribe el contenido de la nota.']);
}

$resumen = mb_strlen($texto) > 90 ? mb_substr($texto, 0, 90) . '…' : $texto;

if ($id > 0) {
    $prev = cv_fetch('cv_notas', $id);
    if (!$prev || (int)$prev['captacion_id'] !== $captId) {
        return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La nota que intentas editar no pertenece a esta captación.']);
    }
    $pdo->prepare('UPDATE cv_notas SET texto = ? WHERE id = ?')->execute([$texto, $id]);
    cv_audit($captId, 'nota', 'Nota editada', (string)$prev['texto'], $resumen);
    $msg = 'Nota actualizada.';
} else {
    $pdo->prepare('INSERT INTO cv_notas (captacion_id, texto, usuario_id, usuario, created_at) VALUES (?,?,?,?,?)')
        ->execute([$captId, $texto, cv_current_user_id(), cv_current_user_name(), cv_now()]);
    $id = (int)$pdo->lastInsertId();
    cv_audit($captId, 'nota', 'Nota añadida', null, $resumen);
    $msg = 'Nota añadida.';
}

cv_touch($captId, 'nota');

return cv_action_respond(['ok' => true, 'type' => 'success', 'id' => $id, 'msg' => $msg]);
