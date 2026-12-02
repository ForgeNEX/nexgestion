<?php
/**
 * pre_simular · Simulador what-if de una partida (NO persiste). Recibe cantidad,
 * margen extra % y, opcionalmente, un proveedor para reevaluar el precio de material.
 * Devuelve (array → JSON) el importe simulado de la partida y el PEC estimado del
 * presupuesto completo sustituyendo esa partida.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_presupuesto_detalle.ver'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$partidaId = (int)($_POST['partida_id'] ?? 0);
$p = $partidaId > 0 ? go_fetch('go_presupuesto_partidas', $partidaId) : null;
if (!$p) return ['ok' => false, 'error' => 'Partida no encontrada'];

$pre = go_fetch('go_presupuestos', (int)$p['presupuesto_id']);
if (!$pre) return ['ok' => false, 'error' => 'Presupuesto no encontrado'];

$cantidad   = go_dec($_POST['cantidad'] ?? '');
$cantidad   = ($cantidad === null) ? (float)$p['cantidad'] : (float)$cantidad;
$margenExtra = (float)(go_dec($_POST['margen'] ?? '0') ?? 0);
$provId     = (int)($_POST['proveedor'] ?? 0);

$pMat = (float)$p['precio_material'];
$fuente = (string)$p['fuente_precio'];

// Reevaluar el precio de material si se fuerza un proveedor concreto
if ($provId > 0 && !empty($p['material_id'])) {
    $st = $pdo->prepare('SELECT precio FROM go_tarifas WHERE material_id=? AND proveedor_id=? AND precio > 0 LIMIT 1');
    $st->execute([(int)$p['material_id'], $provId]);
    $tar = $st->fetchColumn();
    if ($tar !== false && (float)$tar > 0) { $pMat = round((float)$tar, 2); $fuente = 'proveedor'; }
}

$unit = round($pMat + (float)$p['precio_mano_obra'] + (float)$p['precio_indirecto'], 2);
$impNuevo = round($cantidad * $unit, 2);

// PEM simulado = PEM actual − importe viejo + importe nuevo
$pemActual = (float)$pdo->query('SELECT COALESCE(SUM(importe),0) FROM go_presupuesto_partidas WHERE presupuesto_id=' . (int)$pre['id'])->fetchColumn();
$pemSim = round($pemActual - (float)$p['importe'] + $impNuevo, 2);

$tot = go_calc_totales($pemSim, (float)$pre['gg_pct'], (float)$pre['bi_pct'], (float)$pre['indirectos_pct'], (float)$pre['margen_pct'] + $margenExtra);

return [
    'ok'          => true,
    'importe'     => $impNuevo,
    'importe_fmt' => go_money($impNuevo),
    'unitario'    => $unit,
    'fuente'      => $fuente,
    'pem'         => $tot['pem'],
    'pem_fmt'     => go_money($tot['pem']),
    'pec'         => $tot['pec'],
    'pec_fmt'     => go_money($tot['pec']),
];
