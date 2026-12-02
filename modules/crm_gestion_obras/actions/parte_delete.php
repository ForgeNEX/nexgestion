<?php
/** CORECONS · Eliminar un parte diario (y su fichaje/coste si estaba validado). */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_partes.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Parte no indicado.', 'type' => 'error'];

try {
    // Costes y fichajes derivados del parte validado
    $pdo->prepare("DELETE FROM go_costes WHERE origen='fichaje' AND origen_id IN (SELECT id FROM go_fichajes WHERE parte_id=?)")->execute([$id]);
    $pdo->prepare("DELETE FROM go_fichajes WHERE parte_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM go_partes WHERE id = ?")->execute([$id]);
    go_audit('rrhh', 'go_partes', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Parte eliminado.', 'type' => 'success'];
