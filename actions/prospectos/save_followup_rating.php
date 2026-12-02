<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$prospectId = (int) ($_POST['id'] ?? 0);
$rating = max(1, min(3, (int) ($_POST['rating'] ?? 0)));
$userId = isset($current_user_id) ? (int) $current_user_id : 0;

if ($prospectId <= 0 || $rating <= 0 || $userId <= 0) {
    return ['ok' => false, 'error' => 'No se pudo guardar la prioridad.'];
}

try {
    $stmtProspect = $pdo->prepare('SELECT id FROM prospects WHERE id = :id LIMIT 1');
    $stmtProspect->execute([':id' => $prospectId]);
    if (!$stmtProspect->fetchColumn()) {
        return ['ok' => false, 'error' => 'Prospecto no encontrado.'];
    }

    $settingKey = 'prospect_followup_rating_' . $prospectId;
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $stmt = $pdo->prepare('
            INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
            VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(user_id, setting_key) DO UPDATE SET
                setting_value = excluded.setting_value,
                updated_at = CURRENT_TIMESTAMP
        ');
    } else {
        $stmt = $pdo->prepare('
            INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
            VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_at = CURRENT_TIMESTAMP
        ');
    }
    $stmt->execute([
        ':user_id' => $userId,
        ':setting_key' => $settingKey,
        ':setting_value' => (string) $rating,
    ]);

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error save_followup_rating prospect: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la prioridad.'];
}

