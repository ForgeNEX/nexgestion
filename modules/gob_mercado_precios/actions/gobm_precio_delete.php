<?php
/**
 * NEX Obras · gob_mercado_precios · Elimina un precio de mercado.
 * Si estaba promocionado al Banco de precios, la fila del banco NO se toca (es
 * de gob_presupuestos y puede estar usándose en presupuestos vivos): se avisa
 * de que hay que retirarla allí si procede.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_precios.eliminar', 'gobm_estudio_detalle.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$p = $id > 0 ? gob_fetch('gob_mp_precios', $id) : null;
if (!$p) return ['ok' => false, 'msg' => 'Ese precio ya no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_mp_precios WHERE id = ?')->execute([$id]);
    gob_audit('mercado_precios', 'gob_mp_precios', $id, 'eliminar', 'concepto', $p['concepto'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

gobm_estudio_recalc($pdo, (int)($p['estudio_id'] ?? 0));

$msg = 'Precio «' . $p['concepto'] . '» eliminado.';
if ((int)$p['banco_id'] > 0) {
    $msg .= ' Seguía existiendo en el Banco de precios (código ' . gobm_codigo_banco($p) . '): si ya no lo quieres ahí, bórralo desde Presupuestos IA → Banco de precios.';
}
return ['ok' => true, 'type' => 'success', 'msg' => $msg];
