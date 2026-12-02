<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_polizas.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PÓLIZAS · borrado suave (restaurable desde Ajustes → Papelera).
 * Cancela además las gestiones de renovación vivas de la póliza.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('eliminar');
$id = (int)($_POST['id'] ?? 0);
$p = cs_fetch('cs_polizas', $id);
if (!$p) return ['ok' => false, 'msg' => 'Póliza no encontrada.', 'type' => 'error'];

$pdo->prepare("UPDATE cs_polizas SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
cs_audit('polizas', $id, 'eliminar', null, $p['policy_number'], null);

// Renovaciones pendientes de esta póliza → canceladas (la gestión muere con ella)
$st = $pdo->prepare("UPDATE cs_renovaciones SET status = 'cancelado', cancelled_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                     WHERE policy_id = ? AND status IN ('pendiente','contactado','en_negociacion')");
$st->execute([$id]);
$nRen = $st->rowCount();

return ['ok' => true, 'msg' => 'Póliza «' . $p['policy_number'] . '» eliminada. Puedes restaurarla desde la papelera.'
        . ($nRen > 0 ? ' Se cancelaron ' . $nRen . ' gestión(es) de renovación.' : '')];
