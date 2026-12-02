<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$userId   = (int)($GLOBALS['current_user_id'] ?? ($_SESSION['user_id'] ?? 0));
if ($userId <= 0) return ['ok' => false, 'error' => 'Usuario no identificado.'];
$vistaId  = trim($_POST['vista_id'] ?? 'proveedores_panel');
$columnas = trim($_POST['columnas_json'] ?? '');
$decoded  = json_decode($columnas, true);
if (!is_array($decoded)) return ['ok' => false, 'error' => 'Configuración JSON no válida.'];
try {
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $pdo->prepare('INSERT INTO prov_column_config (user_id, vista_id, columnas_json) VALUES (?,?,?) ON DUPLICATE KEY UPDATE columnas_json=VALUES(columnas_json)')
            ->execute([$userId, $vistaId, $columnas]);
    } else {
        $pdo->prepare('INSERT OR REPLACE INTO prov_column_config (user_id, vista_id, columnas_json) VALUES (?,?,?)')
            ->execute([$userId, $vistaId, $columnas]);
    }
    return ['ok' => true, 'message' => 'Columnas guardadas.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar las columnas.'];
}
