<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · doc_toggle — marca o desmarca un ítem del checklist
 * de documentación de la captación.
 *
 * El estado «entregado» es del ÍTEM, no de cada adjunto: si el ítem ya tiene
 * filas en cv_documentos se actualizan todas; si no tiene ninguna, se crea una
 * fila sin fichero que guarda la marca. Audita y marca actividad (cv_touch).
 *
 * POST: captacion_id, item_id | item_clave, entregado (0|1).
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

$itemId    = (int)($_POST['item_id'] ?? 0);
$itemClave = trim((string)($_POST['item_clave'] ?? ''));
$item      = null;
if ($itemId > 0) {
    $item = cv_fetch('cv_doc_items', $itemId);
} elseif ($itemClave !== '') {
    $st = $pdo->prepare('SELECT * FROM cv_doc_items WHERE clave = ? LIMIT 1');
    $st->execute([$itemClave]);
    $item = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
if (!$item) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El ítem del checklist no existe.']);
}
$itemId    = (int)$item['id'];
$itemClave = (string)$item['clave'];

$entregado = (int)($_POST['entregado'] ?? 0) === 1 ? 1 : 0;

$st = $pdo->prepare('SELECT COUNT(*) FROM cv_documentos WHERE captacion_id = ? AND item_clave = ?');
$st->execute([$captId, $itemClave]);
$existen = (int)$st->fetchColumn();

if ($existen > 0) {
    $pdo->prepare('UPDATE cv_documentos SET entregado = ?, updated_at = ? WHERE captacion_id = ? AND item_clave = ?')
        ->execute([$entregado, cv_now(), $captId, $itemClave]);
} else {
    $pdo->prepare('INSERT INTO cv_documentos (captacion_id, item_id, item_clave, nombre, entregado, usuario, created_at, updated_at)
                   VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$captId, $itemId, $itemClave, (string)$item['nombre'], $entregado, cv_current_user_name(), cv_now(), cv_now()]);
}

cv_audit($captId, 'documento', (string)$item['nombre'],
         $entregado === 1 ? 'Pendiente' : 'Entregado',
         $entregado === 1 ? 'Entregado' : 'Pendiente');
cv_touch($captId, 'documento');

$prog = cv_doc_progreso($captId);

return cv_action_respond([
    'ok' => true, 'type' => 'success', 'entregado' => $entregado, 'pct' => (int)$prog['pct'],
    'msg' => (string)$item['nombre'] . ($entregado === 1 ? ' marcado como entregado.' : ' marcado como pendiente.'),
]);
