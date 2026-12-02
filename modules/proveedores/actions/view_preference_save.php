<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_panel.ver'], ['POST']);
if (!$guard['ok']) return $guard;

$userId = (int)($GLOBALS['current_user_id'] ?? ($_SESSION['user_id'] ?? 0));
$vista  = trim($_POST['vista'] ?? 'tabla');
if (!in_array($vista, ['tabla','kanban','tarjetas','mapa'], true)) $vista = 'tabla';
if ($userId <= 0) return ['ok' => false, 'error' => 'Usuario no identificado.'];
try {
    $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($__drv === 'mysql') {
        $pdo->prepare('INSERT INTO prov_view_preferences (user_id, vista_preferida) VALUES (?,?) ON DUPLICATE KEY UPDATE vista_preferida=VALUES(vista_preferida)')->execute([$userId, $vista]);
    } else {
        $pdo->prepare('INSERT OR REPLACE INTO prov_view_preferences (user_id, vista_preferida) VALUES (?,?)')->execute([$userId, $vista]);
    }
    return ['ok' => true, 'message' => 'Vista guardada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la preferencia de vista.'];
}
