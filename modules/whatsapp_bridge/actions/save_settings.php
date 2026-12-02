<?php
require_once __DIR__ . '/_guard.php';
$guard = whatsapp_bridge_action_bootstrap(__FILE__, ['whatsapp_bridge.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';

$enabled = ((string) ($_POST['whatsapp_enabled'] ?? '0')) === '1' ? '1' : '0';

try {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("
            INSERT INTO settings (key, value)
            VALUES (:key, :value)
            ON CONFLICT(key) DO UPDATE SET value = excluded.value
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ");
    }
    $stmt->execute([
        ':key' => 'whatsapp_enabled',
        ':value' => $enabled,
    ]);

    return [
        'ok' => true,
        'error' => null,
        'result_type' => 'whatsapp_settings_saved',
        'message' => 'Configuración de WhatsApp actualizada.',
    ];
} catch (Throwable $e) {
    error_log('whatsapp_bridge save_settings error: ' . $e->getMessage());
    return [
        'ok' => false,
        'error' => 'No se pudo guardar la configuración de WhatsApp.',
        'result_type' => 'whatsapp_settings_saved',
    ];
}

