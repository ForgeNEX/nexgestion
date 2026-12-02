<?php
/** CORECONS · D2 CRM — Eliminación permanente de un lead (y su timeline). */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.eliminar'], ['POST']);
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

$id = (int)($_POST['id'] ?? 0);
$lead = $id > 0 ? go_fetch('go_leads', $id) : null;
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];

try {
    $pdo->prepare("DELETE FROM go_interacciones WHERE entity_type='lead' AND entity_id=?")->execute([$id]);
    $pdo->prepare("DELETE FROM go_leads WHERE id=?")->execute([$id]);
    if (function_exists('core_notif_delete_entity_notifications')) {
        core_notif_delete_entity_notifications($pdo, 'lead', $id);
    }
    go_audit('crm', 'go_leads', $id, 'eliminar', 'nombre', $lead['nombre'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Lead «' . $lead['nombre'] . '» eliminado.', 'type' => 'success'];
