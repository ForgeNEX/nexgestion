<?php
/**
 * gobp_plt_partida_delete · Elimina una partida de una plantilla de presupuesto
 * (gob_plantilla_partidas). Auditado.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_plantillas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? gob_fetch('gob_plantilla_partidas', $id) : null;
if (!$row) return ['ok' => false, 'msg' => 'Partida de plantilla no encontrada.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_plantilla_partidas WHERE id = ?')->execute([$id]);
    gob_audit('config', 'gob_plantilla_partidas', $id, 'eliminar', null, $row['descripcion'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida eliminada de la plantilla.', 'type' => 'success'];
