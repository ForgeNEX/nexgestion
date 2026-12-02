<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$allTabs     = ['productos', 'analisis', 'pedidos'];
$visibleTabs = array_intersect((array)($_POST['tabs'] ?? []), $allTabs);

try {
    $driverName = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $valor = json_encode(array_values($visibleTabs));
    if ($driverName === 'mysql') {
        $pdo->prepare('INSERT INTO prov_module_settings (clave, valor) VALUES ("tabs_visible", ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)')->execute([$valor]);
    } else {
        $pdo->prepare('INSERT OR REPLACE INTO prov_module_settings (clave, valor) VALUES ("tabs_visible", ?)')->execute([$valor]);
    }
    return ['ok' => true, 'message' => 'Pestañas guardadas correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la configuración de pestañas.'];
}
