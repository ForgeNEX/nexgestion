<?php
/**
 * Grupo Huerta · Eliminar una versión de documento de obra. Borra el fichero de
 * storage/ solo si ninguna otra fila lo referencia.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$d  = $id > 0 ? hue_fetch('hue_documentos', $id) : null;
if (!$d) return ['ok' => false, 'msg' => 'El documento no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM hue_documentos WHERE id = ?')->execute([$id]);
    if (!empty($d['file_name'])) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM hue_documentos WHERE file_name = ?');
        $st->execute([$d['file_name']]);
        if ((int)$st->fetchColumn() === 0) {
            $p = app_module_upload_dir('huerta_erp', 'obras') . '/' . basename((string)$d['file_name']);
            if (is_file($p)) @unlink($p);
        }
    }
    hue_audit('obras', 'hue_documentos', $id, 'eliminar', 'nombre', $d['nombre'] . ' v' . $d['version'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Documento «' . $d['nombre'] . '» v' . $d['version'] . ' eliminado.', 'type' => 'success'];
