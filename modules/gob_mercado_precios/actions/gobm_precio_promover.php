<?php
/**
 * NEX Obras · gob_mercado_precios · Promociona precio(s) de mercado al BANCO DE
 * PRECIOS (gob_precios de gob_presupuestos), que es la 4ª fuente de la cascada
 * del motor de Presupuestos IA. Con esto el trabajo de investigación deja de ser
 * documentación y pasa a alimentar los presupuestos.
 *
 * Degrada honestamente si gob_presupuestos no está instalado (ver
 * gobm_promover_al_banco en lib.php). Idempotente: repromocionar actualiza.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_precios.promover', 'gobm_estudio_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

if (!gobm_banco_disponible($pdo)) {
    return ['ok' => false, 'type' => 'warning',
            'msg' => 'El Banco de precios no está disponible: hace falta el módulo «Presupuestos IA» (gob_presupuestos) instalado y activo. Tus precios siguen guardados aquí y podrás promocionarlos cuando lo esté.'];
}

$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
if (!$ids) {
    $uno = (int)($_POST['id'] ?? 0);
    if ($uno > 0) $ids = [$uno];
}
if (!$ids) return ['ok' => false, 'msg' => 'No hay ningún precio seleccionado.', 'type' => 'error'];

$ok = 0; $fallos = []; $ultimo = '';
foreach ($ids as $pid) {
    $r = gobm_promover_al_banco($pdo, $pid);
    if ($r['ok']) { $ok++; $ultimo = (string)$r['msg']; }
    else          { $fallos[] = (string)$r['msg']; }
}

if ($ok === 0) {
    return ['ok' => false, 'type' => 'error',
            'msg' => 'No se promocionó ningún precio. ' . ($fallos[0] ?? '')];
}
if (count($ids) === 1) {
    return ['ok' => true, 'type' => 'success', 'msg' => $ultimo];
}

$msg = $ok . ' ' . ($ok === 1 ? 'precio promocionado' : 'precios promocionados') . ' al Banco de precios. Ya los usa la cascada de Presupuestos IA.';
if ($fallos) $msg .= ' ' . count($fallos) . ' no se pudieron promocionar (' . $fallos[0] . ')';
return ['ok' => true, 'type' => $fallos ? 'warning' : 'success', 'msg' => $msg];
