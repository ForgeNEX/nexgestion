<?php
/** CORECONS · Eliminar un fichaje y su coste imputado a la obra. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_fichajes.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Fichaje no indicado.', 'type' => 'error'];

try {
    $pdo->prepare("DELETE FROM go_costes WHERE origen='fichaje' AND origen_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM go_fichajes WHERE id = ?")->execute([$id]);
    go_audit('rrhh', 'go_fichajes', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Fichaje eliminado.', 'type' => 'success'];
