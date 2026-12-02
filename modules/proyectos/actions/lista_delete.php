<?php
/**
 * PROYECTOS · actions/lista_delete.php — elimina una lista (pj_listas).
 * Las tareas de la lista NO se borran: pasan a lista_id NULL.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.eliminar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$lista = $id > 0 ? pj_fetch('pj_listas', $id) : null;
if (!$lista) {
    return ['ok' => false, 'msg' => 'La lista no existe.', 'type' => 'error'];
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE pj_tareas SET lista_id = NULL WHERE lista_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM pj_listas WHERE id = ?')->execute([$id]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'msg' => 'Error al eliminar la lista: ' . $e->getMessage(), 'type' => 'error'];
}

pj_audit((int)$lista['proyecto_id'], 'pj_listas', $id, 'eliminar', null, $lista['nombre'], null);

return ['ok' => true, 'type' => 'success',
        'msg' => 'Lista «' . $lista['nombre'] . '» eliminada. Sus tareas quedan sin lista.'];
