<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_comisiones.gestionar'], ['POST']);
if (!$guard['ok']) { return $guard; }
require_once __DIR__ . '/_common.php';

$type = trim((string) ($_POST['type'] ?? ''));
$id = (int) ($_POST['id'] ?? 0);
$tables = [
    'config' => 'mod_energia_comisiones_config',
    'objective' => 'mod_energia_comisiones_objetivos',
    'rule' => 'mod_energia_comisiones_reglas',
];
if ($id <= 0 || !isset($tables[$type]) || !energia_table_exists($pdo, $tables[$type])) {
    return ['ok' => false, 'error' => 'No se encontró la configuración de comisión solicitada.'];
}

try {
    $table = $tables[$type];
    $legacyStmt = $pdo->prepare('SELECT legacy_iberlux_id FROM ' . $table . ' WHERE id = ? LIMIT 1');
    $legacyStmt->execute([$id]);
    $legacyId = $legacyStmt->fetchColumn();
    if ($legacyId === false) {
        return ['ok' => false, 'error' => 'La configuración ya no existe.'];
    }
    if ($legacyId !== null && $legacyId !== '') {
        return ['ok' => false, 'error' => 'No se puede eliminar una configuración importada de Iberlux: conserva su clave de migración. Desactívala en su lugar.'];
    }
    $delete = $pdo->prepare('DELETE FROM ' . $table . ' WHERE id = ?');
    $delete->execute([$id]);
    return ['ok' => true, 'message' => 'Configuración de comisión eliminada.'];
} catch (Throwable $e) {
    error_log('[energia] delete_comision_catalog: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la configuración de comisión.'];
}
