<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$userId = (int)gpc_post('user_id', 0);
$sectorId = (int)gpc_post('sector_id', 0);
if ($userId <= 0 || $sectorId <= 0) return ['ok' => false, 'error' => 'Datos requeridos.'];
try {
    $pdo->prepare("DELETE FROM mod_gpc_sector_grants WHERE user_id = ? AND sector_id = ?")
        ->execute([$userId, $sectorId]);
    $_GET['tab'] = 'permissions';
    return ['ok' => true, 'message' => 'Permiso retirado.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error.']; }
