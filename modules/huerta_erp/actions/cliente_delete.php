<?php
/**
 * Grupo Huerta · D2 CRM — Elimina un cliente de la tabla core clients.
 * Bloquea el borrado si tiene obras, presupuestos o cobros (trazabilidad):
 * primero hay que reasignar o cerrar esos registros.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_clientes.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';
// Fichero del core: cargarlo solo si existe (el resto del modulo sigue este
// mismo patron). Un require duro aqui convertia un core sin ese fichero en
// un fatal 500 al borrar, y este endpoint no usa nada de el.
$__coreNotif = __DIR__ . '/../../../src/Notifications/core_activity_notifications.php';
if (is_file($__coreNotif)) { require_once $__coreNotif; }

$id  = (int)($_POST['id'] ?? 0);
$cli = $id > 0 ? hue_fetch('clients', $id) : null;
if (!$cli) return ['ok' => false, 'msg' => 'El cliente no existe.', 'type' => 'error'];

$refs = [];
foreach (['hue_obras' => 'obras', 'hue_presupuestos' => 'presupuestos', 'hue_tesoreria' => 'cobros'] as $tabla => $label) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM $tabla WHERE client_id=?");
    $st->execute([$id]);
    $n = (int)$st->fetchColumn();
    if ($n > 0) $refs[] = $n . ' ' . $label;
}
if ($refs) {
    return ['ok' => false, 'msg' => 'No se puede eliminar: el cliente tiene ' . implode(', ', $refs) . ' asociados.', 'type' => 'error'];
}

try {
    $pdo->prepare("DELETE FROM hue_interacciones WHERE client_id=? OR (entity_type='cliente' AND entity_id=?)")->execute([$id, $id]);
    $pdo->prepare("DELETE FROM clients WHERE id=?")->execute([$id]);
    if (function_exists('core_notif_delete_entity_notifications')) {
        core_notif_delete_entity_notifications($pdo, 'client', $id);
    }
    hue_audit('crm', 'clients', $id, 'eliminar', 'name', $cli['name'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Cliente «' . $cli['name'] . '» eliminado.', 'type' => 'success'];
