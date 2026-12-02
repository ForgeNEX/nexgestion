<?php
/**
 * PROYECTOS · actions/doc_delete.php — Elimina un documento adjunto del
 * proyecto (solo la referencia pj_documentos; el fichero de core_media, si
 * existe, pertenece al módulo Medios y no se toca).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.eliminar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$d  = $id > 0 ? pj_fetch('pj_documentos', $id) : null;
if (!$d) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Documento no encontrado.'];
}

try {
    $pdo->prepare('DELETE FROM pj_documentos WHERE id = ?')->execute([$id]);
    pj_audit((int)$d['proyecto_id'], 'pj_documentos', $id, 'eliminar', 'nombre', $d['nombre'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al eliminar el documento: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Documento «' . (string)$d['nombre'] . '» eliminado.'];
