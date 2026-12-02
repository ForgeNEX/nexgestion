<?php
/**
 * gobf_certdoc_delete · Elimina una versión de documento justificativo de una
 * certificación (fila de gob_certificacion_documentos + fichero en storage/
 * si lo tenía). No borra el histórico de otras versiones.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_certificaciones.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$id  = (int)($_POST['id'] ?? 0);
$doc = $id > 0 ? gob_fetch('gob_certificacion_documentos', $id) : null;
if (!$doc) return ['ok' => false, 'msg' => 'El documento no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_certificacion_documentos WHERE id = ?')->execute([$id]);
    if (!empty($doc['file_name'])) {
        $path = app_module_upload_dir('gob_finanzas') . '/' . basename((string)$doc['file_name']);
        if (is_file($path)) @unlink($path);
    }
    gob_audit('finanzas', 'gob_certificacion_documentos', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar el documento: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Documento eliminado.', 'type' => 'success'];
