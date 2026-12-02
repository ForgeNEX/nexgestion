<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
try {
    $pdo->exec("UPDATE mod_gpc_notifications SET read_at = CURRENT_TIMESTAMP WHERE read_at IS NULL");
    return ['ok' => true, 'message' => 'Todas las notificaciones marcadas como leídas.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo actualizar.'];
}
