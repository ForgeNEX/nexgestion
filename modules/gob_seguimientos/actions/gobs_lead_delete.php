<?php
/** NEX Obras · gob_seguimientos — Eliminación permanente de un lead (y su timeline). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
// Notificaciones de actividad del core: solo si el fichero existe (en el
// preview standalone no está; en producción sí).
$__gobsNotif = __DIR__ . '/../../../src/Notifications/core_activity_notifications.php';
if (is_file($__gobsNotif)) require_once $__gobsNotif;

$id = (int)($_POST['id'] ?? 0);
$lead = $id > 0 ? gob_fetch('gob_leads', $id) : null;
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];

try {
    if (gob_table_exists($pdo, 'gob_interacciones')) { // timeline de gob_clientes360: limpiar solo si está
        $pdo->prepare("DELETE FROM gob_interacciones WHERE entity_type='lead' AND entity_id=?")->execute([$id]);
    }
    $pdo->prepare("DELETE FROM gob_leads WHERE id=?")->execute([$id]);
    if (function_exists('core_notif_delete_entity_notifications')) core_notif_delete_entity_notifications($pdo, 'lead', $id);
    gob_audit('crm', 'gob_leads', $id, 'eliminar', 'nombre', $lead['nombre'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Lead «' . $lead['nombre'] . '» eliminado.', 'type' => 'success'];
