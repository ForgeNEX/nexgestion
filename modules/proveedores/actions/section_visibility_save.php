<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$userId   = (int)($GLOBALS['current_user_id'] ?? ($_SESSION['user_id'] ?? 0));
if ($userId <= 0) return ['ok' => false, 'error' => 'Usuario no identificado.'];
$secciones= (array)($_POST['secciones'] ?? []);
$orden    = (array)($_POST['orden'] ?? []);

$seccionesJson = json_encode(array_values(array_map('strval', $secciones)));
$ordenJson     = json_encode(array_values(array_map('strval', $orden)));

try {
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $pdo->prepare('INSERT INTO prov_section_config (user_id, secciones_visibles_json, orden_secciones_json) VALUES (?,?,?) ON DUPLICATE KEY UPDATE secciones_visibles_json=VALUES(secciones_visibles_json), orden_secciones_json=VALUES(orden_secciones_json)')
            ->execute([$userId, $seccionesJson, $ordenJson]);
    } else {
        $pdo->prepare('INSERT OR REPLACE INTO prov_section_config (user_id, secciones_visibles_json, orden_secciones_json) VALUES (?,?,?)')
            ->execute([$userId, $seccionesJson, $ordenJson]);
    }
    return ['ok' => true, 'message' => 'Secciones guardadas.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar las secciones.'];
}
