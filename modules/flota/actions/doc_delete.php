<?php
/**
 * FLOTA · doc_delete — elimina un documento: fichero físico (mediateca del
 * core o storage/docs para documentos legado), fila de fl_documentos y su
 * índice en core_media si lo tuviera (media_id, best-effort).
 * POST id. Historial tipo 'documento'.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$doc = $id > 0 ? fl_fetch('fl_documentos', $id) : null;
if (!$doc) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El documento no existe.']);
}

$abs = fl_documento_path((string)$doc['path']);
if ($abs !== null && is_file($abs)) @unlink($abs);

if (!empty($doc['media_id'])) {
    try { $pdo->prepare('DELETE FROM core_media WHERE id = ?')->execute([(int)$doc['media_id']]); } catch (Throwable $e) {}
}

$pdo->prepare('DELETE FROM fl_documentos WHERE id = ?')->execute([$id]);

fl_historial_log((int)$doc['vehiculo_id'], 'documento', (string)$doc['tipo'], (string)$doc['filename'], 'Documento eliminado');

return fl_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Documento eliminado.']);
