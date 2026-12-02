<?php
/**
 * NEX Obras · gob_obras · Eliminar una versión de documento de obra. Borra el fichero de
 * storage/ solo si ninguna otra fila lo referencia.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$d  = $id > 0 ? gob_fetch('gob_documentos', $id) : null;
if (!$d) return ['ok' => false, 'msg' => 'El documento no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_documentos WHERE id = ?')->execute([$id]);
    if (!empty($d['file_name'])) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM gob_documentos WHERE file_name = ?');
        $st->execute([$d['file_name']]);
        if ((int)$st->fetchColumn() === 0) {
            $p = app_module_upload_dir('gob_obras') . '/' . basename((string)$d['file_name']);
            if (is_file($p)) @unlink($p);
        }
    }
    gob_audit('obras', 'gob_documentos', $id, 'eliminar', 'nombre', $d['nombre'] . ' v' . $d['version'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Documento «' . $d['nombre'] . '» v' . $d['version'] . ' eliminado.', 'type' => 'success'];
