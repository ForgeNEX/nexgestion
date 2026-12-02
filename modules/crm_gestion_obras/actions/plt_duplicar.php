<?php
/**
 * plt_duplicar · Duplica una plantilla de presupuesto COMPLETA: fila de
 * go_plantillas (nombre + " (copia)") y todas sus go_plantilla_partidas.
 * Redirige (HX-Redirect) a la nueva plantilla para editarla.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_plantillas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$plt = $id > 0 ? go_fetch('go_plantillas', $id) : null;
if (!$plt) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];

try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();

    $pdo->prepare('INSERT INTO go_plantillas (nombre, tipo_obra, gg_pct, bi_pct, indirectos_pct) VALUES (?,?,?,?,?)')
        ->execute([$plt['nombre'] . ' (copia)', $plt['tipo_obra'], $plt['gg_pct'], $plt['bi_pct'], $plt['indirectos_pct']]);
    $nuevoId = (int)$pdo->lastInsertId();

    $st = $pdo->prepare('SELECT * FROM go_plantilla_partidas WHERE plantilla_id = ? ORDER BY orden, id');
    $st->execute([$id]);
    $ins = $pdo->prepare('INSERT INTO go_plantilla_partidas (plantilla_id, capitulo, codigo, descripcion, unidad, cantidad_ref, categoria_mo, horas_mo, material_id, orden) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $ins->execute([$nuevoId, $p['capitulo'], $p['codigo'], $p['descripcion'], $p['unidad'],
                       $p['cantidad_ref'], $p['categoria_mo'], $p['horas_mo'], $p['material_id'], $p['orden']]);
        $n++;
    }
    go_audit('config', 'go_plantillas', $nuevoId, 'duplicar', null, $plt['nombre'], $n . ' partidas copiadas');
    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al duplicar: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: router.php?view=obras_plantillas&id=' . $nuevoId . '&saved=1');
return;
