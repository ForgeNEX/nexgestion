<?php
/**
 * FLOTA · Acción vehiculo_delete — baja lógica (soft delete).
 * NUNCA hace DELETE: marca deleted_at y registra historial 'sistema'.
 * Si el vehículo tiene operación activa, se deja intacta (queda en histórico).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_panel.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));
$vehiculo = $id ? fl_vehiculo($id) : null;
if (!$vehiculo) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El vehículo no existe o ya fue eliminado.']);
}

$ahora = fl_now();
$pdo->prepare('UPDATE fl_vehiculos SET deleted_at = ?, updated_at = ? WHERE id = ?')
    ->execute([$ahora, $ahora, $id]);

fl_historial_log($id, 'sistema', 'Vehículo eliminado (baja lógica)', fl_vehiculo_label($vehiculo), null);

return fl_action_respond(['ok' => true, 'msg' => 'Vehículo eliminado. Se conserva en el histórico.']);
