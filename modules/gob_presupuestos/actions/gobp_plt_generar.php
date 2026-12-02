<?php
/**
 * gobp_plt_generar · "Generar presupuesto desde esta plantilla" con un clic: crea un
 * presupuesto en borrador copiando los capítulos/partidas de la plantilla
 * (precio consolidado en vivo con gobp_consolidar_partida, misma lógica que
 * gobp_pre_desde_plantilla) y sus márgenes gg_pct/bi_pct/indirectos_pct COPIADOS
 * (no referenciados: editar la plantilla después no toca este presupuesto).
 * Éxito → HX-Redirect al detalle del presupuesto nuevo.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_plantillas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$plantId  = (int)($_POST['plantilla_id'] ?? 0);
$clientId = (int)($_POST['client_id'] ?? 0);

$plt = $plantId > 0 ? gob_fetch('gob_plantillas', $plantId) : null;
if (!$plt) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];
if ($clientId <= 0) return ['ok' => false, 'msg' => 'Selecciona un cliente para generar el presupuesto.', 'type' => 'error'];

try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();

    $numero = gob_next_number($pdo, 'PRE');
    $pdo->prepare("INSERT INTO gob_presupuestos (numero, client_id, tipo_obra, origen, plantilla_id, gg_pct, bi_pct, indirectos_pct, margen_pct, estado, version, created_by)
                   VALUES (?,?,?,?,?,?,?,?,0,'borrador',1,?)")
        ->execute([$numero, $clientId, $plt['tipo_obra'], 'plantilla', $plantId, $plt['gg_pct'], $plt['bi_pct'], $plt['indirectos_pct'], gob_current_user_id()]);
    $id = (int)$pdo->lastInsertId();

    $st = $pdo->prepare('SELECT * FROM gob_plantilla_partidas WHERE plantilla_id=? ORDER BY orden, id');
    $st->execute([$plantId]);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC);

    $caps = []; // nombre capítulo => id nuevo
    $insCap = $pdo->prepare('INSERT INTO gob_presupuesto_capitulos (presupuesto_id, codigo, nombre, orden) VALUES (?,?,?,?)');
    $insPar = $pdo->prepare('INSERT INTO gob_presupuesto_partidas
        (presupuesto_id, capitulo_id, codigo, descripcion, unidad, cantidad, precio_material, precio_mano_obra, precio_indirecto, precio_unitario, importe, material_id, categoria_mo, horas_mo, fuente_precio, orden)
        VALUES (?,?,?,?,?,?,?,?,0,?,?,?,?,?,?,?)');

    $capOrden = 0; $parOrden = 0;
    foreach ($filas as $pp) {
        $capNombre = trim((string)$pp['capitulo']) ?: 'General';
        if (!isset($caps[$capNombre])) {
            $capOrden += 10;
            $insCap->execute([$id, '', $capNombre, $capOrden]);
            $caps[$capNombre] = (int)$pdo->lastInsertId();
        }
        $capId = $caps[$capNombre];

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
        $c = gobp_consolidar_partida($pdo, $partida);
        $unit = round((float)$c['precio_material'] + (float)$c['precio_mano_obra'], 2);
        $imp  = round((float)$pp['cantidad_ref'] * $unit, 2);
        $parOrden += 10;

        $insPar->execute([
            $id, $capId, (string)$pp['codigo'], (string)$pp['descripcion'], (string)$pp['unidad'], (float)$pp['cantidad_ref'],
            round((float)$c['precio_material'], 2), round((float)$c['precio_mano_obra'], 2), $unit, $imp,
            $pp['material_id'] ?: null, (string)($pp['categoria_mo'] ?? '') ?: null, (float)$pp['horas_mo'], (string)$c['fuente_precio'], $parOrden,
        ]);
    }

    gobp_recalc_presupuesto($pdo, $id);
    $preRow = gob_fetch('gob_presupuestos', $id);
    if ($preRow) {
        $resumen = gobp_resumen_ia_presupuesto($pdo, $preRow);
        $pdo->prepare('UPDATE gob_presupuestos SET resumen_ia=? WHERE id=?')->execute([$resumen, $id]);
    }

    gob_audit('presupuestos', 'gob_presupuestos', $id, 'crear', null, null, $numero . ' (desde plantilla ' . $plt['nombre'] . ')');
    if ($pdo->inTransaction()) $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al generar el presupuesto: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: ' . gob_admin_url('router.php?view=gobp_presupuesto_detalle&id=' . $id . '&saved=1'));
return;
