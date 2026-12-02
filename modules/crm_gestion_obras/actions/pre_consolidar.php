<?php
/**
 * pre_consolidar · Consolida en vivo los precios del presupuesto contra las fuentes
 * reales (go_consolidar_presupuesto): tarifas de proveedor, catálogo, histórico,
 * banco y coste/hora de RRHH. Devuelve un flash con el nº de cambios aplicados.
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

$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$pre = $id > 0 ? go_fetch('go_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];

$r = go_consolidar_presupuesto($pdo, $id);
if (empty($r['ok'])) {
    return ['ok' => false, 'msg' => $r['error'] ?? 'No se pudo consolidar.', 'type' => 'error'];
}

// Refrescar el resumen IA tras el recálculo
$preRow = go_fetch('go_presupuestos', $id);
if ($preRow) {
    $pdo->prepare('UPDATE go_presupuestos SET resumen_ia=? WHERE id=?')->execute([go_resumen_ia_presupuesto($pdo, $preRow), $id]);
}

$n = count($r['cambios']);
$msg = $n === 0
    ? 'Precios ya consolidados: sin cambios. PEC ' . go_money($r['pec']) . '.'
    : $n . ' cambio(s) de precio aplicados · nuevo PEC ' . go_money($r['pec']) . '.';

return ['ok' => true, 'msg' => $msg, 'type' => 'success', 'cambios' => $r['cambios'], 'pec' => $r['pec']];
