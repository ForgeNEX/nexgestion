<?php
/**
 * gobf_fin_desviaciones · Informe de desviaciones bajo demanda (botón
 * "Comprobar desviaciones" en Control financiero, NO automático). Aplica el
 * umbral por obra (o el global gob_umbral_desviacion si la obra no tiene uno
 * propio) y devuelve (JSON) las obras en riesgo/desviadas para pintar un
 * panel/modal resumen — la tabla principal de finanzas.php ya muestra la
 * desviación fila a fila; esto es el agregado bajo demanda para revisar o
 * exportar.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_finanzas.ver'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
if (!gob_module_active('gob_obras') || !is_file(__DIR__ . '/../../gob_obras/lib.php')) {
    return ['ok' => false, 'msg' => 'Instala el módulo Obras y proyectos para comprobar desviaciones.', 'type' => 'warning'];
}
require_once __DIR__ . '/../../gob_obras/lib.php';

$umbralGlobal = (float)gob_setting_get('gob_umbral_desviacion', 10);
if ($umbralGlobal <= 0) $umbralGlobal = 10.0;

$st = $pdo->query('SELECT * FROM gob_obras ORDER BY numero');
$obras = $st->fetchAll(PDO::FETCH_ASSOC);

$estadosDesv = ['ok' => 'En presupuesto', 'riesgo' => 'En riesgo', 'desviada' => 'Desviada'];
$items = [];
$totalDesv = 0.0;
foreach ($obras as $o) {
    // Umbral efectivo: el de la obra si está configurado (>0), si no el global de Ajustes.
    if ((float)($o['umbral_desviacion_pct'] ?? 0) <= 0) {
        $o['umbral_desviacion_pct'] = $umbralGlobal;
    }
    $d = gobo_desviacion_obra($pdo, $o);
    if ($d['sin_datos']) continue; // sin coste real, no hay nada que informar
    if ($d['estado'] === 'ok') continue;
    $totalDesv += $d['desviacion'];
    $items[] = [
        'obra_id'     => (int)$o['id'],
        'numero'      => $o['numero'],
        'nombre'      => $o['nombre'],
        'baseline'    => $d['baseline'],
        'baseline_fmt'=> gob_money($d['baseline']),
        'real'        => $d['real'],
        'real_fmt'    => gob_money($d['real']),
        'desviacion'  => $d['desviacion'],
        'desviacion_fmt' => gob_money($d['desviacion']),
        'pct'         => $d['pct'],
        'pct_fmt'     => gob_pct($d['pct'], 1),
        'umbral'      => (float)$o['umbral_desviacion_pct'],
        'estado'      => $d['estado'],
        'estado_label'=> $estadosDesv[$d['estado']] ?? $d['estado'],
    ];
}

gob_audit('finanzas', 'gob_obras', 0, 'informe_desviaciones', 'obras_fuera_rango', null, (string)count($items));

return [
    'ok'        => true,
    'generado'  => date('d/m/Y H:i'),
    'umbral_global' => $umbralGlobal,
    'total'     => count($items),
    'total_desviacion_fmt' => gob_money($totalDesv),
    'items'     => $items,
];
