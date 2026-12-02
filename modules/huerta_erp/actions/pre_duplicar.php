<?php
/**
 * pre_duplicar · Crea una nueva versión (borrador) de un presupuesto copiando sus
 * capítulos y partidas. version = max(version del linaje)+1, parent_id = origen.
 * Devuelve ['ok'=>true,'id'=>nuevoId] (el frontend puede navegar al nuevo detalle).
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_presupuestos.duplicar', 'hue_presupuesto_detalle.duplicar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$pre = $id > 0 ? hue_fetch('hue_presupuestos', $id) : null;
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];

try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();

    $numero  = hue_next_number($pdo, 'PRE');
    $version = (int)$pre['version'] + 1;

    $pdo->prepare("INSERT INTO hue_presupuestos
        (numero, client_id, oportunidad_id, tipo_obra, origen, plantilla_id, pem, gg_pct, bi_pct, indirectos_pct, margen_pct, pec, valido_hasta, estado, version, parent_id, resumen_ia, notas, created_by)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?, 'borrador', ?, ?, ?, ?, ?)")
        ->execute([
            $numero, $pre['client_id'], $pre['oportunidad_id'], $pre['tipo_obra'], $pre['origen'], $pre['plantilla_id'],
            $pre['pem'], $pre['gg_pct'], $pre['bi_pct'], $pre['indirectos_pct'], $pre['margen_pct'], $pre['pec'],
            $pre['valido_hasta'], $version, $id, $pre['resumen_ia'], $pre['notas'], hue_current_user_id(),
        ]);
    $newId = (int)$pdo->lastInsertId();

    // Copiar capítulos manteniendo el mapeo para reasignar las partidas
    $stCap = $pdo->prepare('SELECT * FROM hue_presupuesto_capitulos WHERE presupuesto_id=? ORDER BY orden, id');
    $stCap->execute([$id]);
    $insCap = $pdo->prepare('INSERT INTO hue_presupuesto_capitulos (presupuesto_id, codigo, nombre, orden) VALUES (?,?,?,?)');
    $insPar = $pdo->prepare('INSERT INTO hue_presupuesto_partidas
        (presupuesto_id, capitulo_id, codigo, descripcion, unidad, cantidad, precio_material, precio_mano_obra, precio_indirecto, precio_unitario, importe, material_id, proveedor_id, categoria_mo, horas_mo, rendimiento, fuente_precio, orden)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');

    foreach ($stCap->fetchAll(PDO::FETCH_ASSOC) as $cap) {
        $insCap->execute([$newId, $cap['codigo'], $cap['nombre'], $cap['orden']]);
        $newCapId = (int)$pdo->lastInsertId();
        $stPar = $pdo->prepare('SELECT * FROM hue_presupuesto_partidas WHERE capitulo_id=? ORDER BY orden, id');
        $stPar->execute([(int)$cap['id']]);
        foreach ($stPar->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $insPar->execute([
                $newId, $newCapId, $p['codigo'], $p['descripcion'], $p['unidad'], $p['cantidad'],
                $p['precio_material'], $p['precio_mano_obra'], $p['precio_indirecto'], $p['precio_unitario'], $p['importe'],
                $p['material_id'], $p['proveedor_id'], $p['categoria_mo'], $p['horas_mo'], $p['rendimiento'], $p['fuente_precio'], $p['orden'],
            ]);
        }
    }

    hue_recalc_presupuesto($pdo, $newId);
    hue_audit('presupuestos', 'hue_presupuestos', $newId, 'crear', null, null, $numero . ' (v' . $version . ' desde ' . $pre['numero'] . ')');

    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al duplicar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'id' => $newId, 'numero' => $numero, 'msg' => 'Nueva versión ' . $numero . ' creada.', 'type' => 'success'];
