<?php
/** CORECONS · D2 CRM — Elimina una oportunidad del pipeline. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$id  = (int)($_POST['id'] ?? 0);
$opp = $id > 0 ? go_fetch('go_oportunidades', $id) : null;
if (!$opp) return go_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);

try {
    $pdo->prepare("DELETE FROM go_oportunidades WHERE id=?")->execute([$id]);
    go_audit('crm', 'go_oportunidades', $id, 'eliminar', 'nombre', $opp['nombre'], null);
} catch (Throwable $e) {
    return go_action_respond(['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error']);
}

return go_action_respond(['ok' => true, 'msg' => 'Oportunidad «' . $opp['nombre'] . '» eliminada.', 'type' => 'success']);
