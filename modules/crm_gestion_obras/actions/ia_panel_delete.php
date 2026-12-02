<?php
/**
 * ia_panel_delete · Restablece el panel IA del usuario actual: elimina su fila
 * de go_paneles y la vista vuelve a la selección de widgets por defecto.
 * Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_ia_paneles.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$userId = go_current_user_id();
try {
    $st = $pdo->prepare('DELETE FROM go_paneles WHERE user_id = ?');
    $st->execute([$userId]);
    $n = $st->rowCount();
    go_audit('ia', 'go_paneles', 0, 'restablecer', null, null, $n . ' panel(es) eliminados');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al restablecer el panel: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $n > 0 ? 'Panel restablecido a la configuración por defecto.' : 'No había panel guardado: ya usas la configuración por defecto.', 'type' => 'success'];
