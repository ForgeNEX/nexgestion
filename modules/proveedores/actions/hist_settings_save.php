<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$umbral  = max(0, (float)str_replace(',', '.', trim($_POST['hist_alerta_umbral'] ?? '0')));
$periodo = in_array(trim($_POST['hist_periodo_defecto'] ?? ''), ['3m','6m','12m','full'], true) ? trim($_POST['hist_periodo_defecto']) : 'full';
$cols = [
    'precio_anterior' => !empty($_POST['col_precio_anterior']),
    'variacion'       => !empty($_POST['col_variacion']),
    'usuario'         => !empty($_POST['col_usuario']),
];

try {
    $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $__upsert = $__drv === 'mysql'
        ? 'INSERT INTO prov_module_settings (clave, valor) VALUES (?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)'
        : 'INSERT OR REPLACE INTO prov_module_settings (clave, valor) VALUES (?,?)';
    $pdo->prepare($__upsert)->execute(['hist_alerta_umbral',    (string)$umbral]);
    $pdo->prepare($__upsert)->execute(['hist_periodo_defecto',  $periodo]);
    $pdo->prepare($__upsert)->execute(['hist_cols_visible',     json_encode($cols)]);
    return ['ok' => true, 'message' => 'Configuración del historial de precios guardada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la configuración.'];
}
