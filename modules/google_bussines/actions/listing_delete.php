<?php
/**
 * GOOGLE BUSINESS · Acción listing_delete — baja lógica de ficha (OLA 1B).
 * Soft delete (deleted_at, regla dura §9): el historial y los datos asociados
 * se conservan. Deja traza en gb_historial (tipo 'sistema').
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_listings.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$l   = $id ? gb_listing($id) : null;
if (!$l) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o ya fue eliminada.']);
}

$pdo->prepare('UPDATE gb_listings SET deleted_at = ?, updated_at = ? WHERE id = ?')
    ->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $id]);

gb_historial_log($id, 'sistema', 'Baja de ficha', (string)$l['nombre'], 'Eliminada (baja lógica)');

// Si estaba fijada como ficha activa del switcher, se limpia la elección.
if ((int)gb_setting_get('gb_listing_activo', 0) === $id) {
    gb_setting_set('gb_listing_activo', 0);
}

return gb_action_respond(['ok' => true, 'msg' => 'Ficha «' . $l['nombre'] . '» eliminada (su historial se conserva).']);
