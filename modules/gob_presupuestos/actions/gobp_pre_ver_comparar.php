<?php
/**
 * gobp_pre_ver_comparar · Comparación lado a lado (JSON) de dos versiones del mismo
 * presupuesto (cadena por parent_id): cabecera, capítulos/partidas y totales
 * PEM/PEC de cada una. Lo consume el panel "Comparar versiones" del detalle.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_detalle.ver'], ['GET']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

if (!function_exists('gobp_ver_comparar_lado')) {
function gobp_ver_comparar_lado(PDO $pdo, int $id): ?array {
    $pre = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;
    if (!$pre) return null;

    $st = $pdo->prepare('SELECT * FROM gob_presupuesto_capitulos WHERE presupuesto_id=? ORDER BY orden, id');
    $st->execute([$id]);
    $caps = $st->fetchAll(PDO::FETCH_ASSOC);

    $stP = $pdo->prepare('SELECT * FROM gob_presupuesto_partidas WHERE presupuesto_id=? ORDER BY orden, id');
    $stP->execute([$id]);
    $partidas = [];
    foreach ($stP->fetchAll(PDO::FETCH_ASSOC) as $p) { $partidas[(int)$p['capitulo_id']][] = $p; }

    $out = [];
    foreach ($caps as $cap) {
        $parts = $partidas[(int)$cap['id']] ?? [];
        $sub = 0.0; foreach ($parts as $pp) $sub += (float)$pp['importe'];
        $out[] = [
            'nombre'   => (string)$cap['nombre'],
            'subtotal' => round($sub, 2),
            'subtotal_fmt' => gob_money($sub),
            'partidas' => array_map(fn($pp) => [
                'codigo' => (string)$pp['codigo'], 'descripcion' => (string)$pp['descripcion'],
                'cantidad' => (float)$pp['cantidad'], 'unidad' => (string)$pp['unidad'],
                'precio_unitario_fmt' => gob_money($pp['precio_unitario']),
                'importe' => (float)$pp['importe'], 'importe_fmt' => gob_money($pp['importe']),
            ], $parts),
        ];
    }

    $tot = gobp_calc_totales((float)$pre['pem'], (float)$pre['gg_pct'], (float)$pre['bi_pct'], (float)$pre['indirectos_pct'], (float)$pre['margen_pct']);

    return [
        'id' => (int)$pre['id'], 'numero' => (string)$pre['numero'], 'version' => (int)$pre['version'],
        'estado' => (string)$pre['estado'], 'estado_label' => gobp_estados_presupuesto()[$pre['estado']]['label'] ?? $pre['estado'],
        'created_at' => gob_date_es($pre['created_at']),
        'pem' => $tot['pem'], 'pem_fmt' => gob_money($tot['pem']),
        'pec' => $tot['pec'], 'pec_fmt' => gob_money($tot['pec']),
        'capitulos' => $out,
    ];
}
}

$idA = (int)($_GET['id_a'] ?? 0);
$idB = (int)($_GET['id_b'] ?? 0);

$a = gobp_ver_comparar_lado($pdo, $idA);
$b = gobp_ver_comparar_lado($pdo, $idB);

if (!$a || !$b) return ['ok' => false, 'msg' => 'Una o ambas versiones no se han encontrado.', 'a' => $a, 'b' => $b];

return ['ok' => true, 'a' => $a, 'b' => $b];
