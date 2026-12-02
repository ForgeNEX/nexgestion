<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cumplimiento.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CUMPLIMIENTO · eliminar documento normativo.
 * cs_compliance_docs no tiene deleted_at → borrado físico según esquema
 * (queda rastro en cs_audit_log; el fichero adjunto cs_files se conserva).
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');

$id  = (int)($_POST['id'] ?? 0);
$doc = cs_fetch('cs_compliance_docs', $id);
if (!$doc) return ['ok' => false, 'msg' => 'Documento no encontrado.', 'type' => 'error'];

$label = cs_compliance_types()[$doc['doc_type']] ?? $doc['doc_type'];
$pdo->prepare('DELETE FROM cs_compliance_docs WHERE id = ?')->execute([$id]);
cs_audit('cumplimiento', $id, 'eliminar', null,
    $label . ' · ' . ($doc['client_name_cache'] ?: '#' . $doc['client_id']) . ' (' . $doc['status'] . ')', null);

return ['ok' => true, 'msg' => 'Documento «' . $label . '» de '
       . ($doc['client_name_cache'] ?: 'cliente #' . $doc['client_id']) . ' eliminado.'];
