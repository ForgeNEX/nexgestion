<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_comisiones.gestionar'], ['POST']);
if (!$guard['ok']) { return $guard; }
require_once __DIR__ . '/_common.php';

if (!energia_table_exists($pdo, 'mod_energia_comisiones_reglas')) {
    return ['ok' => false, 'error' => 'Actualiza el módulo para gestionar reglas de comisión.'];
}

$id = (int) ($_POST['id'] ?? 0);
$carrierId = (int) ($_POST['comercializadora_id'] ?? 0) ?: null;
$tariffId = (int) ($_POST['tarifa_id'] ?? 0) ?: null;
$beneficiaryType = trim((string) ($_POST['beneficiario_tipo'] ?? ''));
$userId = (int) ($_POST['beneficiario_user_id'] ?? 0) ?: null;
$gerenciaId = (int) ($_POST['beneficiario_gerencia_id'] ?? 0) ?: null;
$calculationType = trim((string) ($_POST['tipo_calculo'] ?? 'fijo'));
$value = round((float) ($_POST['valor'] ?? 0), 2);
$maintenanceInput = trim((string) ($_POST['valor_mant'] ?? ''));
$maintenanceValue = $maintenanceInput === '' ? null : round((float) $maintenanceInput, 2);

if (!in_array($beneficiaryType, ['usuario', 'gerencia'], true) || !in_array($calculationType, ['porcentaje', 'fijo', 'objetivos'], true)) {
    return ['ok' => false, 'error' => 'La regla contiene un tipo no válido.'];
}
if ($value < 0 || ($maintenanceValue !== null && $maintenanceValue < 0) || ($calculationType === 'porcentaje' && $value > 100)) {
    return ['ok' => false, 'error' => 'Introduce valores de comisión válidos. El porcentaje no puede superar 100.'];
}
if (($beneficiaryType === 'usuario' && $userId === null) || ($beneficiaryType === 'gerencia' && $gerenciaId === null)) {
    return ['ok' => false, 'error' => 'Selecciona el beneficiario de la regla.'];
}

try {
    if ($carrierId !== null) {
        $stmt = $pdo->prepare('SELECT id FROM mod_energia_comercializadoras WHERE id = ?');
        $stmt->execute([$carrierId]);
        if (!$stmt->fetchColumn()) { return ['ok' => false, 'error' => 'La comercializadora no está disponible.']; }
    }
    if ($tariffId !== null) {
        $stmt = $pdo->prepare('SELECT id, comercializadora_id FROM mod_energia_tarifas WHERE id = ?');
        $stmt->execute([$tariffId]);
        $tariff = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$tariff || ($carrierId !== null && (int) $tariff['comercializadora_id'] !== $carrierId)) {
            return ['ok' => false, 'error' => 'La tarifa no coincide con el alcance de comercializadora elegido.'];
        }
        if ($carrierId === null) { $carrierId = (int) $tariff['comercializadora_id']; }
    }
    if ($userId !== null) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ?'); $stmt->execute([$userId]);
        if (!$stmt->fetchColumn()) { return ['ok' => false, 'error' => 'El usuario beneficiario no existe.']; }
    }
    if ($gerenciaId !== null) {
        $stmt = $pdo->prepare('SELECT id FROM mod_energia_gerencias WHERE id = ?'); $stmt->execute([$gerenciaId]);
        if (!$stmt->fetchColumn()) { return ['ok' => false, 'error' => 'La gerencia beneficiaria no existe.']; }
    }
    $values = [$carrierId, $tariffId, $beneficiaryType, $beneficiaryType === 'usuario' ? $userId : null, $beneficiaryType === 'gerencia' ? $gerenciaId : null, $calculationType, $value, $maintenanceValue, isset($_POST['activo']) ? 1 : 0];
    if ($id > 0) {
        $stmt = $pdo->prepare('UPDATE mod_energia_comisiones_reglas SET comercializadora_id=?, tarifa_id=?, beneficiario_tipo=?, beneficiario_user_id=?, beneficiario_gerencia_id=?, tipo_calculo=?, valor=?, valor_mant=?, activo=? WHERE id=?');
        $stmt->execute([...$values, $id]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO mod_energia_comisiones_reglas (comercializadora_id, tarifa_id, beneficiario_tipo, beneficiario_user_id, beneficiario_gerencia_id, tipo_calculo, valor, valor_mant, activo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute($values);
    }
    return ['ok' => true, 'message' => 'Regla de comisión guardada.'];
} catch (Throwable $e) {
    error_log('[energia] save_comision_rule: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la regla de comisión.'];
}
