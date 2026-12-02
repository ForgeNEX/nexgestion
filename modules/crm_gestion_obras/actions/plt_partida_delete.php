<?php
/**
 * plt_partida_delete · Elimina una partida de una plantilla de presupuesto
 * (go_plantilla_partidas). Auditado.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_plantillas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? go_fetch('go_plantilla_partidas', $id) : null;
if (!$row) return ['ok' => false, 'msg' => 'Partida de plantilla no encontrada.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM go_plantilla_partidas WHERE id = ?')->execute([$id]);
    go_audit('config', 'go_plantilla_partidas', $id, 'eliminar', null, $row['descripcion'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida eliminada de la plantilla.', 'type' => 'success'];
