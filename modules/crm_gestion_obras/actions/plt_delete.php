<?php
/**
 * plt_delete · Elimina una plantilla de presupuesto y todas sus partidas
 * (go_plantillas + go_plantilla_partidas). No afecta a presupuestos ya
 * generados a partir de ella. Auditado.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_plantillas.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$plt = $id > 0 ? go_fetch('go_plantillas', $id) : null;
if (!$plt) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];

try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM go_plantilla_partidas WHERE plantilla_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_plantillas WHERE id = ?')->execute([$id]);
    go_audit('config', 'go_plantillas', $id, 'eliminar', null, $plt['nombre'], null);
    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Plantilla "' . $plt['nombre'] . '" eliminada con sus partidas.', 'type' => 'success'];
