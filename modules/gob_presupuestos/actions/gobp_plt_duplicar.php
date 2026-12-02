<?php
/**
 * gobp_plt_duplicar · Duplica una plantilla de presupuesto COMPLETA: fila de
 * gob_plantillas (nombre + " (copia)") y todas sus gob_plantilla_partidas.
 * Redirige (HX-Redirect) a la nueva plantilla para editarla.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_plantillas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$plt = $id > 0 ? gob_fetch('gob_plantillas', $id) : null;
if (!$plt) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];

try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();

    $pdo->prepare('INSERT INTO gob_plantillas (nombre, tipo_obra, gg_pct, bi_pct, indirectos_pct) VALUES (?,?,?,?,?)')
        ->execute([$plt['nombre'] . ' (copia)', $plt['tipo_obra'], $plt['gg_pct'], $plt['bi_pct'], $plt['indirectos_pct']]);
    $nuevoId = (int)$pdo->lastInsertId();

    $st = $pdo->prepare('SELECT * FROM gob_plantilla_partidas WHERE plantilla_id = ? ORDER BY orden, id');
    $st->execute([$id]);
    $ins = $pdo->prepare('INSERT INTO gob_plantilla_partidas (plantilla_id, capitulo, codigo, descripcion, unidad, cantidad_ref, categoria_mo, horas_mo, material_id, orden) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $ins->execute([$nuevoId, $p['capitulo'], $p['codigo'], $p['descripcion'], $p['unidad'],
                       $p['cantidad_ref'], $p['categoria_mo'], $p['horas_mo'], $p['material_id'], $p['orden']]);
        $n++;
    }
    gob_audit('config', 'gob_plantillas', $nuevoId, 'duplicar', null, $plt['nombre'], $n . ' partidas copiadas');
    // Commit incondicional: esta acción termina con HX-Redirect (return no-array);
    // no debe quedar la persistencia pendiente de un commit externo que quizá no llegue.
    if ($pdo->inTransaction()) $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al duplicar: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: ' . gob_admin_url('router.php?view=gobp_plantillas&id=' . $nuevoId . '&saved=1'));
return;
