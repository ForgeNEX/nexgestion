<?php
require_once __DIR__ . '/_guard.php';

$guard = zulip_action_bootstrap(['zulip_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

/** @var PDO $pdo */
$currentSettings = zulip_get_settings($pdo);
$enabled = ((string) ($_POST['zulip_enabled'] ?? '0')) === '1' ? 1 : 0;
$botEmail = trim((string) ($_POST['zulip_bot_email'] ?? ''));
$channel = trim((string) ($_POST['zulip_channel'] ?? ''));
$apiKey = trim((string) ($_POST['zulip_api_key'] ?? ''));

$startedTransaction = false;
try {
    $baseUrl = zulip_normalize_base_url((string) ($_POST['zulip_base_url'] ?? ''));
    if (!filter_var($botEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($botEmail, 'UTF-8') > 190) {
        throw new InvalidArgumentException('El email del bot de Zulip no es válido.');
    }
    if ($channel === '' || mb_strlen($channel, 'UTF-8') > 120 || preg_match('/[\r\n]/', $channel) === 1) {
        throw new InvalidArgumentException('El canal de Zulip es obligatorio y no puede superar 120 caracteres.');
    }
    if (preg_match('/[\r\n]/', $apiKey) === 1 || mb_strlen($apiKey, 'UTF-8') > 255) {
        throw new InvalidArgumentException('La API key de Zulip no es válida.');
    }

    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $startedTransaction = true;
    }

    $currentAuthorization = zulip_get_authorization($pdo);
    $currentBotEmail = trim((string) ($currentSettings['bot_email'] ?? ''));
    if ($apiKey !== '') {
        if (!function_exists('app_secret_vault')) {
            throw new RuntimeException('El vault de secretos del core no está disponible.');
        }
        $authorization = 'Basic ' . base64_encode($botEmail . ':' . $apiKey);
        app_secret_vault()->put(ZULIP_MODULE_SLUG, 'authorization', $authorization, (int) ($GLOBALS['current_user_id'] ?? 0));
    } else {
        $authorization = $currentAuthorization;
        if ($authorization !== null && $currentBotEmail !== '' && strcasecmp($currentBotEmail, $botEmail) !== 0) {
            throw new InvalidArgumentException('Al cambiar el email del bot debes introducir también su API key.');
        }
    }
    if ($enabled === 1 && $authorization === null) {
        throw new InvalidArgumentException('Introduce la API key antes de activar las notificaciones.');
    }

    $settings = array_merge($currentSettings, [
        'base_url' => $baseUrl,
        'bot_email' => $botEmail,
        'channel' => $channel,
        'enabled' => $enabled,
        'last_error' => null,
    ]);
    $bridge = zulip_sync_core_bridge($pdo, $settings, (int) ($GLOBALS['current_user_id'] ?? 0));
    $settings['webhook_endpoint_id'] = $bridge['endpoint_id'];
    $settings['trigger_id'] = $bridge['trigger_id'];
    zulip_save_settings($pdo, $settings);
    if ($startedTransaction) {
        $pdo->commit();
    }

    return [
        'ok' => true,
        'error' => null,
        'result_type' => 'zulip_settings_saved',
        'message' => $enabled === 1 ? 'Zulip configurado y activado.' : 'Configuración guardada. Las notificaciones están desactivadas.',
    ];
} catch (Throwable $exception) {
    if ($startedTransaction && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('zulip save_settings error: ' . $exception->getMessage());
    return [
        'ok' => false,
        'error' => $exception instanceof InvalidArgumentException ? $exception->getMessage() : 'No se pudo guardar la configuración de Zulip.',
        'result_type' => 'zulip_settings_saved',
    ];
}
