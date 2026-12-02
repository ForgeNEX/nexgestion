<?php
/**
 * gobp_plt_delete · Elimina una plantilla de presupuesto y todas sus partidas
 * (gob_plantillas + gob_plantilla_partidas). No afecta a presupuestos ya
 * generados a partir de ella. Auditado.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_plantillas.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$plt = $id > 0 ? gob_fetch('gob_plantillas', $id) : null;
if (!$plt) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];

try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM gob_plantilla_partidas WHERE plantilla_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_plantillas WHERE id = ?')->execute([$id]);
    gob_audit('config', 'gob_plantillas', $id, 'eliminar', null, $plt['nombre'], null);
    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Plantilla "' . $plt['nombre'] . '" eliminada con sus partidas.', 'type' => 'success'];
