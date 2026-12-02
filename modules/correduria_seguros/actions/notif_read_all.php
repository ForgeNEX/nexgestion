<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_dashboard.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** INFRA · marcar todas las notificaciones como leídas. */
require_once __DIR__ . '/../includes/helpers.php';
$pdo->prepare('UPDATE cs_notifications SET is_read = 1 WHERE user_id = ?')
    ->execute([(int)($_SESSION['user_id'] ?? 1)]);
return ['ok' => true, 'msg' => 'Notificaciones marcadas como leídas.'];
