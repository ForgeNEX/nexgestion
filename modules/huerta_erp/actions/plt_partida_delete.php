<?php
/**
 * plt_partida_delete · Elimina una partida de una plantilla de presupuesto
 * (hue_plantilla_partidas). Auditado.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_plantillas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? hue_fetch('hue_plantilla_partidas', $id) : null;
if (!$row) return ['ok' => false, 'msg' => 'Partida de plantilla no encontrada.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM hue_plantilla_partidas WHERE id = ?')->execute([$id]);
    hue_audit('config', 'hue_plantilla_partidas', $id, 'eliminar', null, $row['descripcion'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida eliminada de la plantilla.', 'type' => 'success'];
