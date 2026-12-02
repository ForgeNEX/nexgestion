<?php
/**
 * gobi_ia_panel_delete · Restablece el panel IA del usuario actual: elimina su fila
 * de gob_paneles y la vista vuelve a la selección de widgets por defecto.
 * Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_ia_action_bootstrap(__FILE__, ['gobi_ia_paneles.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$userId = gob_current_user_id();
try {
    $st = $pdo->prepare('DELETE FROM gob_paneles WHERE user_id = ?');
    $st->execute([$userId]);
    $n = $st->rowCount();
    gob_audit('ia', 'gob_paneles', 0, 'restablecer', null, null, $n . ' panel(es) eliminados');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al restablecer el panel: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $n > 0 ? 'Panel restablecido a la configuración por defecto.' : 'No había panel guardado: ya usas la configuración por defecto.', 'type' => 'success'];
