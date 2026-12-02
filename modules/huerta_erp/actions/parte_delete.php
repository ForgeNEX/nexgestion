<?php
/** Grupo Huerta · Eliminar un parte diario (y su coste de mano de obra si estaba validado). */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_partes.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Parte no indicado.', 'type' => 'error'];

try {
    // Coste de mano de obra imputado por el parte validado
    $pdo->prepare("DELETE FROM hue_costes WHERE origen = 'parte' AND origen_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM hue_partes WHERE id = ?")->execute([$id]);
    hue_audit('rrhh', 'hue_partes', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Parte eliminado.', 'type' => 'success'];
