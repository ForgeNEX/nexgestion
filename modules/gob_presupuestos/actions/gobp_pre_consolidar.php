<?php
/**
 * gobp_pre_consolidar · Consolida en vivo los precios del presupuesto contra las fuentes
 * reales (gob_consolidar_presupuesto): tarifas de proveedor, catálogo, histórico,
 * banco y coste/hora de RRHH. Devuelve un flash con el nº de cambios aplicados.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$pre = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];

$r = gobp_consolidar_presupuesto($pdo, $id);
if (empty($r['ok'])) {
    return ['ok' => false, 'msg' => $r['error'] ?? 'No se pudo consolidar.', 'type' => 'error'];
}

// Refrescar el resumen IA tras el recálculo
$preRow = gob_fetch('gob_presupuestos', $id);
if ($preRow) {
    $pdo->prepare('UPDATE gob_presupuestos SET resumen_ia=? WHERE id=?')->execute([gobp_resumen_ia_presupuesto($pdo, $preRow), $id]);
}

$n = count($r['cambios']);
$msg = $n === 0
    ? 'Precios ya consolidados: sin cambios. PEC ' . gob_money($r['pec']) . '.'
    : $n . ' cambio(s) de precio aplicados · nuevo PEC ' . gob_money($r['pec']) . '.';

return ['ok' => true, 'msg' => $msg, 'type' => 'success', 'cambios' => $r['cambios'], 'pec' => $r['pec']];
