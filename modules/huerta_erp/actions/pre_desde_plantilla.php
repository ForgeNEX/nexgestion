<?php
/**
 * pre_desde_plantilla · Construye (array → JSON) la estructura de capítulos/partidas
 * de una plantilla, consolidando el precio real de cada partida en vivo
 * (hue_consolidar_partida: tarifas, catálogo, histórico, banco, coste/hora RRHH).
 * Lo consume el asistente para precargar el paso 3.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_presupuesto_form.crear'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$plantId = (int)($_POST['plantilla_id'] ?? 0);
$plt = $plantId > 0 ? hue_fetch('hue_plantillas', $plantId) : null;
if (!$plt) return ['ok' => false, 'error' => 'Plantilla no encontrada', 'capitulos' => []];

$st = $pdo->prepare('SELECT * FROM hue_plantilla_partidas WHERE plantilla_id=? ORDER BY orden, id');
$st->execute([$plantId]);

$caps = []; // nombre capítulo => índice en $out
$out  = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $pp) {
    $capNombre = trim((string)$pp['capitulo']) ?: 'General';
    if (!isset($caps[$capNombre])) {
        $caps[$capNombre] = count($out);
        $out[] = ['codigo' => '', 'nombre' => $capNombre, 'partidas' => []];
    }

    // Consolidar precio real de la partida en memoria
    $partida = [
        'material_id'      => $pp['material_id'],
        'codigo'           => (string)$pp['codigo'],
        'descripcion'      => (string)$pp['descripcion'],
        'cantidad'         => (float)$pp['cantidad_ref'],
        'precio_material'  => 0.0,
        'precio_mano_obra' => 0.0,
        'precio_indirecto' => 0.0,
        'categoria_mo'     => (string)($pp['categoria_mo'] ?? ''),
        'horas_mo'         => (float)$pp['horas_mo'],
        'fuente_precio'    => 'manual',
    ];
    $c = hue_consolidar_partida($pdo, $partida);

    $out[$caps[$capNombre]]['partidas'][] = [
        'codigo'           => (string)$pp['codigo'],
        'descripcion'      => (string)$pp['descripcion'],
        'unidad'           => (string)$pp['unidad'],
        'cantidad'         => (float)$pp['cantidad_ref'],
        'precio_material'  => round((float)$c['precio_material'], 2),
        'precio_mano_obra' => round((float)$c['precio_mano_obra'], 2),
        'precio_indirecto' => 0.0,
        'horas_mo'         => (float)$pp['horas_mo'],
        'categoria_mo'     => (string)($pp['categoria_mo'] ?? ''),
        'fuente_precio'    => (string)$c['fuente_precio'],
    ];
}

return [
    'ok'             => true,
    'capitulos'      => $out,
    'gg_pct'         => (float)$plt['gg_pct'],
    'bi_pct'         => (float)$plt['bi_pct'],
    'indirectos_pct' => (float)$plt['indirectos_pct'],
    'msg'            => count($out) . ' capítulo(s) cargados desde la plantilla.',
];
