<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · doc_upload — adjunta un documento a la captación.
 *
 * Si llega item_id/item_clave el fichero se asocia a ese ítem del checklist
 * (cv_doc_items) y el ítem queda marcado como entregado (entregado = 1); si no
 * llega ninguno, se guarda como «otro documento» con el nombre libre recibido.
 * Audita (tipo 'documento') y marca actividad (cv_touch).
 *
 * POST: captacion_id, [item_id], [item_clave], [nombre], $_FILES['documento'].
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

// ── Ítem del checklist (opcional) ──────────────────────────────────────────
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
if ($item) {
    $itemId    = (int)$item['id'];
    $itemClave = (string)$item['clave'];
} else {
    $itemId    = 0;
    $itemClave = '';
}

$file = $_FILES['documento'] ?? null;
if (!is_array($file) || !isset($file['tmp_name'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió el fichero (campo documento).']);
}

$r = cv_save_upload($file, 'doc');
if (empty($r['ok'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => (string)$r['error']]);
}

$nombre = trim((string)($_POST['nombre'] ?? ''));
if ($nombre === '') $nombre = $item ? (string)$item['nombre'] : (string)$r['filename'];

$pdo->prepare('INSERT INTO cv_documentos
                (captacion_id, item_id, item_clave, nombre, entregado, path, filename, mime, size, usuario, created_at, updated_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
    ->execute([
        $captId, $itemId > 0 ? $itemId : null, $itemClave !== '' ? $itemClave : null, $nombre, 1,
        $r['path'], $r['filename'], $r['mime'], $r['size'], cv_current_user_name(), cv_now(), cv_now(),
    ]);
$docId = (int)$pdo->lastInsertId();

// El adjunto marca el ítem del checklist como entregado.
if ($itemClave !== '') {
    $pdo->prepare('UPDATE cv_documentos SET entregado = 1, updated_at = ? WHERE captacion_id = ? AND item_clave = ?')
        ->execute([cv_now(), $captId, $itemClave]);
}

cv_audit($captId, 'documento', $nombre, null, 'Documento adjuntado: ' . (string)$r['filename']);
cv_touch($captId, 'documento');

$prog = cv_doc_progreso($captId);

return cv_action_respond([
    'ok' => true, 'type' => 'success', 'id' => $docId, 'pct' => (int)$prog['pct'],
    'msg' => 'Documento «' . (string)$r['filename'] . '» adjuntado correctamente.',
]);
