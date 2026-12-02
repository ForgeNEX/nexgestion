<?php
require_once __DIR__ . '/_guard.php';
$guard = whatsapp_bridge_action_bootstrap(__FILE__, ['whatsapp_bridge.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';

$wserverBase = rtrim(trim((string) app_env('WSERVER_INTERNAL_URL', 'http://wserver:3000')), '/');
$wserverApiKey = trim((string) app_env('WSERVER_API_KEY', ''));
$actorUserId = isset($current_user_id) ? (int) $current_user_id : 0;
$actorGroupId = isset($current_group_id) ? (int) $current_group_id : null;

if ($actorUserId <= 0) {
    return ['ok' => false, 'error' => 'Sesión inválida para operación de seguridad.'];
}

$rateKey = 'wa_forget_session|user:' . $actorUserId;
if (!app_rate_limit_allow($rateKey, 5, 600)) {
    audit_log_staff_action($pdo, $actorUserId, $actorGroupId, 'configuracion_general', 'whatsapp_forget_session_rate_limited', [
        'rate_key' => $rateKey,
        'max_requests' => 5,
        'window_seconds' => 600,
    ]);
    return ['ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos antes de volver a desconectar la sesión.'];
}

if ($wserverBase === '') {
    audit_log_staff_action($pdo, $actorUserId, $actorGroupId, 'configuracion_general', 'whatsapp_forget_session_error', [
        'reason' => 'wserver_base_empty',
    ]);
    return ['ok' => false, 'error' => 'WSERVER_INTERNAL_URL no configurado.'];
}

try {
    $logoutUrl = $wserverBase . '/api/v1/session/logout';
    $ch = curl_init($logoutUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => array_filter([
            'Content-Type: application/json',
            $wserverApiKey !== '' ? 'X-Api-Key: ' . $wserverApiKey : null,
        ]),
        CURLOPT_POSTFIELDS => '{}',
    ]);
    curl_exec($ch);
    curl_close($ch);

    // Rearma sesión para generar nuevo QR inmediatamente.
    $startUrl = $wserverBase . '/api/v1/session/start';
    $chStart = curl_init($startUrl);
    curl_setopt_array($chStart, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => array_filter([
            'Content-Type: application/json',
            $wserverApiKey !== '' ? 'X-Api-Key: ' . $wserverApiKey : null,
        ]),
        CURLOPT_POSTFIELDS => '{}',
    ]);
    curl_exec($chStart);
    curl_close($chStart);

    audit_log_staff_action($pdo, $actorUserId, $actorGroupId, 'configuracion_general', 'whatsapp_forget_session', [
        'wserver_base' => $wserverBase,
        'result' => 'ok',
    ]);
    return ['ok' => true, 'error' => null, 'result_type' => 'whatsapp_forget_session', 'message' => 'Sesión de WhatsApp reiniciada. Escanea el nuevo QR.'];
} catch (Throwable $e) {
    error_log('whatsapp_forget_session error: ' . $e->getMessage());
    audit_log_staff_action($pdo, $actorUserId, $actorGroupId, 'configuracion_general', 'whatsapp_forget_session_error', [
        'reason' => 'exception',
        'message' => mb_substr((string) $e->getMessage(), 0, 180),
    ]);
    return ['ok' => false, 'error' => 'No se pudo reiniciar la sesión de WhatsApp.'];
}
