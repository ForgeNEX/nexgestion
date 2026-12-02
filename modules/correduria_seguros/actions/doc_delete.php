<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_documentos.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DOCUMENTOS · borrado suave (restaurable desde Ajustes → Papelera).
 * El fichero físico y su fila cs_files se conservan.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('eliminar');

$id  = (int)($_POST['id'] ?? 0);
$doc = $id > 0 ? cs_fetch('cs_documents', $id) : null;
if (!$doc) return ['ok' => false, 'msg' => 'Documento no encontrado.', 'type' => 'error'];
$file = cs_fetch('cs_files', (int)$doc['file_id']);

$pdo->prepare("UPDATE cs_documents SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
cs_audit('documentos', $id, 'eliminar', null, (string)($file['original_name'] ?? '#' . $id), null);

return ['ok' => true, 'msg' => 'Documento «' . ($file['original_name'] ?? '#' . $id)
    . '» eliminado. Puedes restaurarlo desde la papelera; el fichero físico se conserva.'];
