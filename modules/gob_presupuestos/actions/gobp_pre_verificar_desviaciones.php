<?php
/**
 * gobp_pre_verificar_desviaciones · Bajo demanda (NO automático): compara el precio de
 * material de cada partida del presupuesto contra el Banco de precios
 * (gobp_precio_banco) y devuelve (JSON) las que superan el umbral configurado
 * (gobp_umbral_desviacion_partidas: gob_umbral_desviacion_partidas si existe,
 * si no el genérico gob_umbral_desviacion que también usa Control financiero).
 * Partidas sin dato en el banco se informan aparte (no es una desviación, es
 * ausencia de referencia — nada inventado).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_detalle.ver'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$pre = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error', 'rows' => []];

$umbral = gobp_umbral_desviacion_partidas();

$st = $pdo->prepare('SELECT * FROM gob_presupuesto_partidas WHERE presupuesto_id = ? ORDER BY orden, id');
$st->execute([$id]);

$desviadas = [];
$sinDato   = 0;
$revisadas = 0;
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
    $revisadas++;
    $ban = gobp_precio_banco($pdo, (string)$p['codigo'], (string)$p['descripcion']);
    if ($ban === null) { $sinDato++; continue; }

    $propio = round((float)$p['precio_material'], 2);
    $banco  = $ban['precio'];
    if ($banco <= 0) { $sinDato++; continue; }

    $pct = round(($propio - $banco) / $banco * 100, 1);
    if (abs($pct) >= $umbral) {
        $desviadas[] = [
            'id'          => (int)$p['id'],
            'descripcion' => (string)$p['descripcion'],
            'codigo'      => (string)$p['codigo'],
            'precio_propio'     => $propio,
            'precio_propio_fmt' => gob_money($propio),
            'precio_banco'      => $banco,
            'precio_banco_fmt'  => gob_money($banco),
            'pct'         => $pct,
            'fuente_banco'=> $ban['fuente'],
        ];
    }
}

usort($desviadas, fn($a, $b) => abs($b['pct']) <=> abs($a['pct']));

return [
    'ok'        => true,
    'umbral'    => $umbral,
    'revisadas' => $revisadas,
    'sin_dato'  => $sinDato,
    'rows'      => $desviadas,
    'msg'       => count($desviadas) > 0
        ? count($desviadas) . ' partida(s) con desviación ≥ ' . $umbral . '% frente al banco de precios.'
        : 'Sin desviaciones ≥ ' . $umbral . '% frente al banco de precios (' . $revisadas . ' partida(s) revisadas, ' . $sinDato . ' sin dato en el banco).',
];
