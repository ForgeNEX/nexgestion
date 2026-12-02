<?php
/**
 * fin_simular · Simulador de escenarios financieros de una obra (NO persiste).
 * Aplica un % de inflación sobre el COSTE PENDIENTE estimado (baseline − coste
 * real acumulado; 0 si ya se superó el baseline) y devuelve (array → JSON) la
 * proyección de coste final, la desviación proyectada y el estado resultante
 * contra el umbral de la obra.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_finanzas.ver'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['obra_id'] ?? 0);
$obra = $id > 0 ? hue_fetch('hue_obras', $id) : null;
if (!$obra) return ['ok' => false, 'error' => 'Obra no encontrada'];

$infl = hue_dec($_POST['inflacion'] ?? '0') ?? 0.0;
if ($infl < -50 || $infl > 200) {
    return ['ok' => false, 'error' => 'Inflación fuera de rango (−50% a 200%).'];
}

$baseline  = round((float)$obra['importe_contratado'], 2);
$real      = hue_coste_real_obra($pdo, $id)['total'];
$pendiente = max(0.0, round($baseline - $real, 2));   // coste aún no incurrido (estimado)

// Escenario: lo pendiente se encarece un infl% → coste final proyectado
$pendienteInflado = round($pendiente * (1 + $infl / 100), 2);
$proyeccion       = round($real + $pendienteInflado, 2);
$desv             = round($proyeccion - $baseline, 2);
$pct              = $baseline > 0 ? round($desv / $baseline * 100, 2) : 0.0;

$umbral = (float)$obra['umbral_desviacion_pct'];
if ($umbral <= 0) $umbral = 10.0;
if ($pct <= 0)                 $estado = 'ok';
elseif ($pct >= $umbral)       $estado = 'desviada';
elseif ($pct >= $umbral / 2)   $estado = 'riesgo';
else                           $estado = 'ok';

return [
    'ok'             => true,
    'obra'           => $obra['numero'],
    'inflacion'      => $infl,
    'baseline'       => $baseline,
    'real'           => $real,
    'pendiente'      => $pendiente,
    'pendiente_fmt'  => hue_money($pendiente),
    'proyeccion'     => $proyeccion,
    'proyeccion_fmt' => hue_money($proyeccion),
    'desviacion'     => $desv,
    'desviacion_fmt' => hue_money($desv),
    'pct'            => $pct,
    'pct_fmt'        => hue_pct($pct),
    'estado'         => $estado,
];
