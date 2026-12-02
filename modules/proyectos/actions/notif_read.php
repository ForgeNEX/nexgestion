<?php
/**
 * PROYECTOS · actions/notif_read.php — marca UNA notificación como leída
 * (id + usuario actual). Devuelve JSON {ok}. Solo afecta a notificaciones del
 * propio usuario (o globales user_id IS NULL). JSON-friendly (array return).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_dashboard.ver'], ['POST']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$uid = pj_current_user_id();
if ($id <= 0) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Notificación no indicada.'];
}

try {
    $st = $pdo->prepare('UPDATE pj_notificaciones SET leida = 1 WHERE id = ? AND (user_id = ? OR user_id IS NULL)');
    $st->execute([$id, $uid]);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al marcar leída: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'id' => $id, 'n' => $st->rowCount()];
