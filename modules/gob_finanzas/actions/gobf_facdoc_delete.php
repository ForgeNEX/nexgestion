<?php
/**
 * gobf_facdoc_delete · Elimina UNA versión de justificante adjunto de una
 * factura (fila de gob_factura_documentos + su fichero de storage/ si ninguna
 * otra fila lo referencia). No toca el resto del histórico de versiones.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$id  = (int)($_POST['id'] ?? 0);
$doc = $id > 0 ? gob_fetch('gob_factura_documentos', $id) : null;
if (!$doc) return ['ok' => false, 'msg' => 'El documento no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_factura_documentos WHERE id = ?')->execute([$id]);
    if (!empty($doc['file_name'])) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM gob_factura_documentos WHERE file_name = ?');
        $st->execute([$doc['file_name']]);
        if ((int)$st->fetchColumn() === 0) {
            $path = app_module_upload_dir('gob_finanzas') . '/' . basename((string)$doc['file_name']);
            if (is_file($path)) @unlink($path);
        }
    }
    gob_audit('finanzas', 'gob_factura_documentos', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar el documento: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Justificante eliminado.', 'type' => 'success'];
