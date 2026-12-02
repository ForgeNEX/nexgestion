<?php
/**
 * CORECONS · Eliminar una versión de documento de obra. Borra el fichero de
 * storage/ solo si ninguna otra fila lo referencia.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$d  = $id > 0 ? go_fetch('go_documentos', $id) : null;
if (!$d) return ['ok' => false, 'msg' => 'El documento no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM go_documentos WHERE id = ?')->execute([$id]);
    if (!empty($d['file_name'])) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM go_documentos WHERE file_name = ?');
        $st->execute([$d['file_name']]);
        if ((int)$st->fetchColumn() === 0) {
            $p = app_module_upload_dir('crm_gestion_obras') . '/' . basename((string)$d['file_name']);
            if (is_file($p)) @unlink($p);
        }
    }
    go_audit('obras', 'go_documentos', $id, 'eliminar', 'nombre', $d['nombre'] . ' v' . $d['version'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Documento «' . $d['nombre'] . '» v' . $d['version'] . ' eliminado.', 'type' => 'success'];
