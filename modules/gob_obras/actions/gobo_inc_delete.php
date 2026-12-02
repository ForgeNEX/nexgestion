<?php
/**
 * NEX Obras · gob_obras · Eliminar incidencia de obra con su historial de acciones y sus
 * evidencias de storage/.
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
$in = $id > 0 ? gob_fetch('gob_incidencias', $id) : null;
if (!$in) return ['ok' => false, 'msg' => 'La incidencia no existe.', 'type' => 'error'];

try {
    foreach ((array)(json_decode((string)$in['evidencias'], true) ?: []) as $f) {
        $p = app_module_upload_dir('gob_obras') . '/' . basename((string)$f);
        if (is_string($f) && $f !== '' && is_file($p)) @unlink($p);
    }
    $pdo->prepare('DELETE FROM gob_incidencia_acciones WHERE incidencia_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_incidencias WHERE id = ?')->execute([$id]);
    gob_audit('obras', 'gob_incidencias', $id, 'eliminar', 'numero', $in['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' eliminada con su historial.', 'type' => 'success'];
