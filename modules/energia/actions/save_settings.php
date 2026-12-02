<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}

$countryCodesRaw = strtolower(trim((string) ($_POST['address_country_codes'] ?? 'es')));
$countryCodes = preg_replace('/[^a-z,]/', '', $countryCodesRaw) ?? '';
$countryCodes = trim($countryCodes, ',');
if ($countryCodes === '') {
    $countryCodes = 'es';
}
$serviceFieldsRaw = trim((string) ($_POST['service_fields_json'] ?? ''));
$serviceFieldsJson = '';
if ($serviceFieldsRaw !== '') {
    $decoded = json_decode($serviceFieldsRaw, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'JSON de campos por servicio no válido.'];
    }
    $serviceFieldsJson = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($serviceFieldsJson)) {
        return ['ok' => false, 'error' => 'No se pudo procesar la configuración de campos por servicio.'];
    }
}
$calculatorRaw = trim((string) ($_POST['calculator_json'] ?? ''));
$calculatorJson = '';
if ($calculatorRaw !== '') {
    $decoded = json_decode($calculatorRaw, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'JSON de calculadora no válido.'];
    }
    $calculatorJson = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($calculatorJson)) {
        return ['ok' => false, 'error' => 'No se pudo procesar la configuración de la calculadora.'];
    }
}
$renewalAlertsEnabled = !empty($_POST['renewal_alerts_enabled']) ? '1' : '0';
$renewalAlertDaysRaw = trim((string) ($_POST['renewal_alert_days'] ?? '30'));
$renewalAlertDays = is_numeric($renewalAlertDaysRaw) ? (int) $renewalAlertDaysRaw : 30;
$renewalAlertDays = max(0, min(365, $renewalAlertDays));
$renewalEscalationRaw = trim((string) ($_POST['renewal_alert_escalation_days'] ?? '30,7,1'));
$renewalEscalationDays = energia_renewal_escalation_days($renewalEscalationRaw);
$renewalEscalationValue = implode(',', $renewalEscalationDays);
$renewalAlertCreateTask = !empty($_POST['renewal_alert_create_task']) ? '1' : '0';
$contractEventsEnabled = !empty($_POST['contract_events_enabled']) ? '1' : '0';
$contractEventsCreateTask = !empty($_POST['contract_events_create_task']) ? '1' : '0';
$contractEventsCreateNote = !empty($_POST['contract_events_create_note']) ? '1' : '0';
$contractEventsFireWebhook = !empty($_POST['contract_events_fire_webhook']) ? '1' : '0';
$contractNotificationsHierarchy = !empty($_POST['contract_notifications_hierarchy_enabled']) ? '1' : '0';
$contractNotificationsAdmins = !empty($_POST['contract_notifications_admins_enabled']) ? '1' : '0';
$contractNotificationsEmailCritical = !empty($_POST['contract_notifications_email_critical']) ? '1' : '0';
$contractAutoExpire = !empty($_POST['contract_auto_expire_enabled']) ? '1' : '0';
$contractAutoExpireStatus = strtolower(trim((string) ($_POST['contract_auto_expire_status'] ?? 'vencido')));
$activeStatusKeys = array_map(static fn(array $status): string => (string) ($status['clave'] ?? ''), array_filter(energia_estados($pdo), static fn(array $status): bool => (int) ($status['activo'] ?? 0) === 1));
if (!in_array($contractAutoExpireStatus, $activeStatusKeys, true)) {
    return ['ok' => false, 'error' => 'El estado configurado para vencimientos debe existir y estar activo.'];
}

try {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value');
    } else {
        $stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    }
    $stmt->execute([
        ':key' => 'mod_energia_address_country_codes',
        ':value' => $countryCodes,
    ]);
    if ($serviceFieldsJson !== '') {
        $stmt->execute([
            ':key' => 'mod_energia_service_fields_json',
            ':value' => $serviceFieldsJson,
        ]);
    }
    if ($calculatorJson !== '') {
        $stmt->execute([
            ':key' => 'mod_energia_calculator_json',
            ':value' => $calculatorJson,
        ]);
    }
    $stmt->execute([
        ':key' => 'mod_energia_renewal_alerts_enabled',
        ':value' => $renewalAlertsEnabled,
    ]);
    $stmt->execute([
        ':key' => 'mod_energia_renewal_alert_days',
        ':value' => (string) $renewalAlertDays,
    ]);
    $stmt->execute([
        ':key' => 'mod_energia_renewal_alert_escalation_days',
        ':value' => $renewalEscalationValue,
    ]);
    $stmt->execute([
        ':key' => 'mod_energia_renewal_alert_create_task',
        ':value' => $renewalAlertCreateTask,
    ]);
    $stmt->execute([
        ':key' => 'mod_energia_contract_events_enabled',
        ':value' => $contractEventsEnabled,
    ]);
    $stmt->execute([
        ':key' => 'mod_energia_contract_events_create_task',
        ':value' => $contractEventsCreateTask,
    ]);
    $stmt->execute([
        ':key' => 'mod_energia_contract_events_create_note',
        ':value' => $contractEventsCreateNote,
    ]);
    $stmt->execute([
        ':key' => 'mod_energia_contract_events_fire_webhook',
        ':value' => $contractEventsFireWebhook,
    ]);
    foreach ([
        'mod_energia_contract_notifications_hierarchy_enabled' => $contractNotificationsHierarchy,
        'mod_energia_contract_notifications_admins_enabled' => $contractNotificationsAdmins,
        'mod_energia_contract_notifications_email_critical' => $contractNotificationsEmailCritical,
        'mod_energia_contract_auto_expire_enabled' => $contractAutoExpire,
        'mod_energia_contract_auto_expire_status' => $contractAutoExpireStatus,
    ] as $key => $value) {
        $stmt->execute([':key' => $key, ':value' => $value]);
    }

    return ['ok' => true, 'message' => 'Configuración guardada.'];
} catch (Throwable $e) {
    error_log('[energia] save_settings: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la configuración de países.'];
}
