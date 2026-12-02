<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_documentos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DOCUMENTOS · acciones en bloque sobre ids[]:
 *   op=visibility + value(0|1) → mostrar/ocultar en el portal del cliente
 *   op=type + type             → cambiar el tipo de documento
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('editar');

$op  = (string)($_POST['op'] ?? '');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
if (!$ids) return ['ok' => false, 'msg' => 'No hay documentos seleccionados.', 'type' => 'error'];
$in = implode(',', $ids);

switch ($op) {
    case 'visibility':
        $value = (string)($_POST['value'] ?? '');
        if ($value !== '0' && $value !== '1') return ['ok' => false, 'msg' => 'Visibilidad no válida.', 'type' => 'error'];
        $to = (int)$value;
        $pdo->exec("UPDATE cs_files SET is_client_visible = {$to}
                    WHERE id IN (SELECT file_id FROM cs_documents WHERE id IN ({$in}) AND deleted_at IS NULL)");
        $pdo->exec("UPDATE cs_documents SET updated_at = CURRENT_TIMESTAMP WHERE id IN ({$in}) AND deleted_at IS NULL");
        foreach ($ids as $did) cs_audit('documentos', $did, 'editar', 'is_client_visible', null, (string)$to);
        return ['ok' => true, 'msg' => count($ids) . ' documento(s) ' . ($to ? 'visibles en' : 'ocultos del') . ' portal del cliente.'];

    case 'type':
        $type = (string)($_POST['type'] ?? '');
        if (!isset(cs_document_types()[$type])) return ['ok' => false, 'msg' => 'Tipo de documento no válido.', 'type' => 'error'];
        $pdo->exec("UPDATE cs_documents SET document_type = " . $pdo->quote($type) . ", updated_at = CURRENT_TIMESTAMP
                    WHERE id IN ({$in}) AND deleted_at IS NULL");
        foreach ($ids as $did) cs_audit('documentos', $did, 'editar', 'document_type', null, $type);
        return ['ok' => true, 'msg' => count($ids) . ' documento(s) cambiados a «' . cs_document_types()[$type]['label'] . '».'];
}
return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
