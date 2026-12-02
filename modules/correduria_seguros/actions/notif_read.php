<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_dashboard.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** INFRA · marcar una notificación como leída. */
require_once __DIR__ . '/../includes/helpers.php';
$id = (int)($_POST['id'] ?? 0);
$pdo->prepare('UPDATE cs_notifications SET is_read = 1 WHERE id = ? AND user_id = ?')
    ->execute([$id, (int)($_SESSION['user_id'] ?? 1)]);
return ['ok' => true];
