<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    $pdo->prepare('UPDATE mod_gpc_notifications SET read_at = CURRENT_TIMESTAMP WHERE id = ? AND read_at IS NULL')->execute([$id]);
    return ['ok' => true, 'message' => 'Notificación marcada como leída.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo actualizar.'];
}
