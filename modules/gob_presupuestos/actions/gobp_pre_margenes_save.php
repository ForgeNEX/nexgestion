<?php
/**
 * gobp_pre_margenes_save · Actualiza los coeficientes GG/BI/indirectos/margen de un
 * presupuesto y recalcula PEM/PEC con el motor. Devuelve flash.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$pre = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];

$gg  = (float)(gob_dec($_POST['gg_pct'] ?? '') ?? $pre['gg_pct']);
$bi  = (float)(gob_dec($_POST['bi_pct'] ?? '') ?? $pre['bi_pct']);
$ind = (float)(gob_dec($_POST['indirectos_pct'] ?? '') ?? $pre['indirectos_pct']);
$mar = (float)(gob_dec($_POST['margen_pct'] ?? '') ?? $pre['margen_pct']);

try {
    $pdo->prepare("UPDATE gob_presupuestos SET gg_pct=?, bi_pct=?, indirectos_pct=?, margen_pct=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$gg, $bi, $ind, $mar, $id]);
    $tot = gobp_recalc_presupuesto($pdo, $id);
    gob_audit('presupuestos', 'gob_presupuestos', $id, 'editar', 'margenes');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Márgenes actualizados · PEC ' . gob_money($tot['pec']) . '.', 'type' => 'success'];
