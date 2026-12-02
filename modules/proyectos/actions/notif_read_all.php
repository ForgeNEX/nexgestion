<?php
/**
 * PROYECTOS · actions/notif_read_all.php — marca TODAS las notificaciones sin
 * leer del usuario actual (y las globales user_id IS NULL) como leídas.
 * Devuelve JSON {ok, n}. JSON-friendly (array return).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_dashboard.ver'], ['POST']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$uid = pj_current_user_id();
try {
    $st = $pdo->prepare('UPDATE pj_notificaciones SET leida = 1 WHERE (user_id = ? OR user_id IS NULL) AND leida = 0');
    $st->execute([$uid]);
    $n = $st->rowCount();
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al marcar leídas: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'n' => $n,
        'msg' => $n > 0 ? ($n === 1 ? '1 notificación marcada como leída.' : $n . ' notificaciones marcadas como leídas.') : 'No había notificaciones sin leer.'];
