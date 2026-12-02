<?php
require_once __DIR__ . '/_guard.php';
$guard = voip_bridge_action_bootstrap(__FILE__, ['voip_panel.configurar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$userId = voip_resolve_user_id();
if ($userId <= 0) {
    return ['ok' => false, 'error' => 'Sesion invalida.'];
}

$sipUsername = trim((string) ($_POST['sip_username'] ?? ''));
$sipPassword = trim((string) ($_POST['sip_password'] ?? ''));
$sipDomain = trim((string) ($_POST['sip_domain'] ?? ''));
$wsUrl = trim((string) ($_POST['ws_url'] ?? ''));
$displayName = trim((string) ($_POST['display_name'] ?? ''));
$outboundPrefix = trim((string) ($_POST['outbound_prefix'] ?? ''));
$enabled = ((string) ($_POST['enabled'] ?? '0')) === '1';

if ($sipUsername === '' || $sipDomain === '' || $wsUrl === '') {
    return ['ok' => false, 'error' => 'Usuario SIP, dominio y URL WS son obligatorios.'];
}
if (!preg_match('/^wss?:\/\//i', $wsUrl)) {
    return ['ok' => false, 'error' => 'La URL WS debe empezar por ws:// o wss://'];
}

try {
    $stmt = $pdo->prepare('SELECT sip_password_enc FROM mod_voip_user_accounts WHERE user_id = :user_id LIMIT 1');
    $stmt->execute([':user_id' => $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    $passwordEnc = '';
    if ($sipPassword !== '') {
        $passwordEnc = voip_encrypt_password($sipPassword);
        if ($passwordEnc === '') {
            return ['ok' => false, 'error' => 'No se pudo cifrar la clave SIP.'];
        }
    } elseif (is_array($row) && trim((string) ($row['sip_password_enc'] ?? '')) !== '') {
        $passwordEnc = (string) $row['sip_password_enc'];
    } else {
        return ['ok' => false, 'error' => 'La clave SIP es obligatoria en el primer guardado.'];
    }

    $ok = voip_upsert_user_account($pdo, $userId, [
        'sip_username' => $sipUsername,
        'sip_password_enc' => $passwordEnc,
        'sip_domain' => $sipDomain,
        'ws_url' => $wsUrl,
        'display_name' => $displayName,
        'outbound_prefix' => $outboundPrefix,
        'enabled' => $enabled,
    ]);

    return [
        'ok' => (bool) $ok,
        'error' => $ok ? null : 'No se pudo guardar la cuenta VoIP.',
        'message' => $ok ? 'Cuenta VoIP guardada.' : null,
    ];
} catch (Throwable $e) {
    error_log('voip save_account error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error guardando cuenta VoIP.'];
}
