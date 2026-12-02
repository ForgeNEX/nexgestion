<?php
/** CORECONS · D2 CRM — Elimina una preventa/reserva. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_preventas.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$id = (int)($_POST['id'] ?? 0);
$pv = $id > 0 ? go_fetch('go_preventas', $id) : null;
if (!$pv) return ['ok' => false, 'msg' => 'La preventa no existe.', 'type' => 'error'];

try {
    $pdo->prepare("DELETE FROM go_preventas WHERE id=?")->execute([$id]);
    go_audit('crm', 'go_preventas', $id, 'eliminar', 'importe_senal', (string)$pv['importe_senal'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Preventa eliminada.', 'type' => 'success'];
