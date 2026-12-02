<?php
/** @var PDO $pdo */
/** @var int $current_user_id */

$status = strtolower(trim((string) ($_POST['status'] ?? '')));
if (!in_array($status, ['active', 'completed', 'dismissed'], true)) {
    return ['ok' => false, 'error' => 'Estado de bienvenida no válido.'];
}

$step = max(0, min(20, (int) ($_POST['step'] ?? 0)));
$state = [
    'status' => $status,
    'step' => $step,
    'updated_at' => date('c'),
];

try {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $sql = $driver === 'sqlite'
        ? 'INSERT INTO user_settings (user_id, setting_key, setting_value) VALUES (:user_id, :setting_key, :setting_value) ON CONFLICT(user_id, setting_key) DO UPDATE SET setting_value = excluded.setting_value'
        : 'INSERT INTO user_settings (user_id, setting_key, setting_value) VALUES (:user_id, :setting_key, :setting_value) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':user_id' => $current_user_id,
        ':setting_key' => 'crm_guided_onboarding_v1',
        ':setting_value' => json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    return ['ok' => true, 'state' => $state];
} catch (Throwable $e) {
    error_log('Error guardando onboarding guiado: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el progreso de la bienvenida.'];
}
