<?php
/**
 * pre_margenes_save · Actualiza los coeficientes GG/BI/indirectos/margen de un
 * presupuesto y recalcula PEM/PEC con el motor. Devuelve flash.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_presupuesto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$pre = $id > 0 ? go_fetch('go_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];

$gg  = (float)(go_dec($_POST['gg_pct'] ?? '') ?? $pre['gg_pct']);
$bi  = (float)(go_dec($_POST['bi_pct'] ?? '') ?? $pre['bi_pct']);
$ind = (float)(go_dec($_POST['indirectos_pct'] ?? '') ?? $pre['indirectos_pct']);
$mar = (float)(go_dec($_POST['margen_pct'] ?? '') ?? $pre['margen_pct']);

try {
    $pdo->prepare("UPDATE go_presupuestos SET gg_pct=?, bi_pct=?, indirectos_pct=?, margen_pct=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([$gg, $bi, $ind, $mar, $id]);
    $tot = go_recalc_presupuesto($pdo, $id);
    go_audit('presupuestos', 'go_presupuestos', $id, 'editar', 'margenes');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Márgenes actualizados · PEC ' . go_money($tot['pec']) . '.', 'type' => 'success'];
