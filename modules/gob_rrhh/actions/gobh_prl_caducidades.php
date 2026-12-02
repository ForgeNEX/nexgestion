<?php
/**
 * NEX Obras · gob_rrhh · "Revisar caducidades" (bajo demanda) del dashboard de
 * PRL: lista formaciones PRL y EPIs caducados o próximos a vencer usando
 * gob_setting_get('gob_dias_alerta', 30) como criterio de "próximos días"
 * (mismo criterio que el resto de la suite). Desde 1.2.0 los EPIs tienen
 * fecha_caducidad propia y entran en el informe con el prefijo «EPI · ».
 * Comparte fuente de datos con la alerta automática de la vista
 * (gobh_caducidades_resumen en lib.php): un solo criterio, no dos.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_prl.ver'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$res = gobh_caducidades_resumen($pdo);
$diasAlerta = (int)$res['dias'];

// Formato común PRL + EPI: el front pinta las dos tablas con las mismas claves.
$fmt = function (array $r, string $prefijo = ''): array {
    return [
        'id'              => (int)$r['id'],
        'trabajador'      => (string)($r['trabajador'] ?? ('#' . $r['trabajador_id'])),
        'formacion'       => $prefijo . (string)$r['concepto'],
        'fecha_caducidad' => gob_date_es($r['fecha_caducidad']),
        'dias'            => (int)round((strtotime((string)$r['fecha_caducidad']) - strtotime(date('Y-m-d'))) / 86400),
    ];
};

$caducadasF = [];
foreach ($res['prl_caducadas'] as $r) $caducadasF[] = $fmt($r);
foreach ($res['epi_caducados'] as $r) $caducadasF[] = $fmt($r, 'EPI · ');
$proximasF = [];
foreach ($res['prl_proximas'] as $r) $proximasF[] = $fmt($r);
foreach ($res['epi_proximos'] as $r) $proximasF[] = $fmt($r, 'EPI · ');

$n = count($caducadasF) + count($proximasF);

return [
    'ok'         => true,
    'msg'        => $n > 0
        ? (count($caducadasF) . ' caducado(s) y ' . count($proximasF) . ' por caducar en ' . $diasAlerta . ' días (formación PRL + EPIs).')
        : 'Sin formaciones ni EPIs caducados o próximos a vencer (' . $diasAlerta . ' días).',
    'type'       => count($caducadasF) > 0 ? 'error' : (count($proximasF) > 0 ? 'warning' : 'success'),
    'dias_alerta'=> $diasAlerta,
    'caducadas'  => $caducadasF,
    'proximas'   => $proximasF,
];
