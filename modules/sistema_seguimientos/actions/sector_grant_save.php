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
$role = (string)gpc_post('role', 'edit');
if ($userId <= 0 || $sectorId <= 0) return ['ok' => false, 'error' => 'Datos requeridos.'];
if (!in_array($role, ['view','edit','admin'], true)) $role = 'edit';
try {
    $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'mysql') {
        $pdo->prepare("INSERT INTO mod_gpc_sector_grants (user_id, sector_id, role) VALUES (?,?,?)
                       ON DUPLICATE KEY UPDATE role = VALUES(role)")
            ->execute([$userId, $sectorId, $role]);
    } else {
        $pdo->prepare("INSERT INTO mod_gpc_sector_grants (user_id, sector_id, role) VALUES (?,?,?)
                       ON CONFLICT(user_id, sector_id) DO UPDATE SET role = excluded.role")
            ->execute([$userId, $sectorId, $role]);
    }
    $_GET['tab'] = 'permissions';
    return ['ok' => true, 'message' => 'Permiso asignado.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'No se pudo guardar: ' . $e->getMessage()]; }
