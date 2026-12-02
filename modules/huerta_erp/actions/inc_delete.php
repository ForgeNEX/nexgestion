<?php
/**
 * Grupo Huerta · Eliminar incidencia de obra con su historial de acciones y sus
 * evidencias de storage/.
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
$in = $id > 0 ? hue_fetch('hue_incidencias', $id) : null;
if (!$in) return ['ok' => false, 'msg' => 'La incidencia no existe.', 'type' => 'error'];

try {
    foreach ((array)(json_decode((string)$in['evidencias'], true) ?: []) as $f) {
        $p = app_module_upload_dir('huerta_erp', 'obras') . '/' . basename((string)$f);
        if (is_string($f) && $f !== '' && is_file($p)) @unlink($p);
    }
    $pdo->prepare('DELETE FROM hue_incidencia_acciones WHERE incidencia_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_incidencias WHERE id = ?')->execute([$id]);
    hue_audit('obras', 'hue_incidencias', $id, 'eliminar', 'numero', $in['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' eliminada con su historial.', 'type' => 'success'];
