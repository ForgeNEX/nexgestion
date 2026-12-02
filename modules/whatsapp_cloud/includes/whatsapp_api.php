<?php
/**
 * whatsapp · Cliente mínimo de WhatsApp Cloud API (Meta Graph API).
 * Credenciales en wa_ajustes (Ajustes > WhatsApp > Conexión), nunca hardcodeadas.
 * Sin credenciales configuradas, las funciones de envío devuelven error controlado
 * (no fallo silencioso) para que el composer lo muestre con botón "Reintentar".
 */

require_once __DIR__ . '/helpers.php';

if (!function_exists('wa_api_configurada')) {
    function wa_api_configurada(PDO $pdo): bool {
        return wa_setting($pdo, 'conexion_phone_number_id') !== '' && wa_setting($pdo, 'conexion_token') !== '';
    }
}

if (!function_exists('wa_api_request')) {
    /** @return array{ok:bool,status:int,body:array,error:?string} */
    function wa_api_request(PDO $pdo, string $method, string $path, array $payload = []): array {
        if (!wa_api_configurada($pdo)) {
            return ['ok' => false, 'status' => 0, 'body' => [], 'error' => 'Conexión de WhatsApp no configurada. Ve a Configuración > WhatsApp.'];
        }
        $version = wa_setting($pdo, 'conexion_api_version', 'v20.0');
        $phoneId = wa_setting($pdo, 'conexion_phone_number_id');
        $token = wa_setting($pdo, 'conexion_token');
        $url = "https://graph.facebook.com/{$version}/" . ($path === '' ? $phoneId : $path);

        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 0, 'body' => [], 'error' => 'La extensión cURL no está disponible en este entorno.'];
        }
        $ch = curl_init($url);
        $headers = ['Authorization: Bearer ' . $token, 'Content-Type: application/json'];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 20,
        ]);
        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'status' => 0, 'body' => [], 'error' => $curlErr !== '' ? $curlErr : 'Error de red al contactar con WhatsApp Cloud API.'];
        }
        $body = json_decode((string) $raw, true) ?: [];
        if ($status < 200 || $status >= 300) {
            $msg = $body['error']['message'] ?? ('HTTP ' . $status);
            return ['ok' => false, 'status' => $status, 'body' => $body, 'error' => $msg];
        }
        return ['ok' => true, 'status' => $status, 'body' => $body, 'error' => null];
    }
}

if (!function_exists('wa_api_send_text')) {
    /** @return array{ok:bool,wa_message_id:?string,error:?string} */
    function wa_api_send_text(PDO $pdo, string $telefonoE164, string $texto): array {
        $to = ltrim(wa_normalize_phone($telefonoE164), '+');
        $res = wa_api_request($pdo, 'POST', '/messages', [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'text',
            'text' => ['preview_url' => true, 'body' => $texto],
        ]);
        if (!$res['ok']) {
            return ['ok' => false, 'wa_message_id' => null, 'error' => $res['error']];
        }
        $wamid = $res['body']['messages'][0]['id'] ?? null;
        return ['ok' => true, 'wa_message_id' => $wamid, 'error' => null];
    }
}

if (!function_exists('wa_api_send_test')) {
    function wa_api_send_test(PDO $pdo, string $telefono): array {
        return wa_api_send_text($pdo, $telefono, 'Mensaje de prueba desde NEXGESTION · WhatsApp Cloud. Si lo recibes, la conexión funciona correctamente. ✅');
    }
}

/** @return array<string,mixed> */
if (!function_exists('wa_send_text_from_conversation')) {
    function wa_send_text_from_conversation(PDO $pdo, int $conversationId, string $text, ?int $actorUserId = null, string $actorName = ''): array {
        $text = trim($text);
        if ($conversationId <= 0 || $text === '') return ['ok' => false, 'error' => 'Conversación y texto son obligatorios.'];
        $stmt = $pdo->prepare('SELECT c.id, ct.telefono, ct.no_contactar FROM wa_conversaciones c INNER JOIN wa_contactos ct ON ct.id = c.contacto_id WHERE c.id = :id');
        $stmt->execute(['id' => $conversationId]);
        $conversation = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($conversation)) return ['ok' => false, 'error' => 'La conversación no existe.'];
        if ((int) $conversation['no_contactar'] === 1) return ['ok' => false, 'error' => 'Este contacto ha solicitado no ser contactado.'];
        if (!wa_puede_enviar_ahora($pdo, $conversationId)) return ['ok' => false, 'error' => 'La ventana de 24h para responder a este contacto está cerrada. Solo puedes enviar plantillas aprobadas por Meta.'];
        $outboundText = $text;
        if (wa_setting($pdo, 'firma_agente_activa', '0') === '1' && $actorName !== '') $outboundText .= "\n— " . $actorName;
        $now = date('Y-m-d H:i:s');
        $insert = $pdo->prepare("INSERT INTO wa_mensajes (conversacion_id, direccion, tipo, contenido, estado, agente_id, creado_en) VALUES (:c, 'out', 'text', :txt, 'sending', :ag, :now)");
        $insert->execute(['c' => $conversationId, 'txt' => $outboundText, 'ag' => $actorUserId, 'now' => $now]);
        $messageId = (int) $pdo->lastInsertId();
        $sent = wa_api_send_text($pdo, (string) $conversation['telefono'], $outboundText);
        $state = $sent['ok'] ? 'sent' : 'failed';
        $error = $sent['ok'] ? null : (string) ($sent['error'] ?? 'Error de entrega');
        $pdo->prepare('UPDATE wa_mensajes SET estado = :estado, wa_message_id = :wamid, error_motivo = :error WHERE id = :id')->execute(['estado' => $state, 'wamid' => $sent['wa_message_id'] ?? null, 'error' => $error, 'id' => $messageId]);
        wa_touch_conversacion($pdo, $conversationId, 'out', 'text', $outboundText);
        $message = ['id' => $messageId, 'conversacion_id' => $conversationId, 'contenido' => $outboundText, 'estado' => $state, 'error_motivo' => $error, 'wa_message_id' => $sent['wa_message_id'] ?? null, 'agente_id' => $actorUserId, 'creado_en' => $now];
        return $sent['ok'] ? ['ok' => true, 'mensaje' => $message] : ['ok' => false, 'error' => $error, 'mensaje' => $message];
    }
}

if (!function_exists('wa_api_verify_signature')) {
    /** Valida X-Hub-Signature-256 (HMAC-SHA256 del body con el App Secret de Meta). */
    function wa_api_verify_signature(PDO $pdo, string $rawBody, ?string $headerSignature): bool {
        $secret = wa_setting($pdo, 'conexion_app_secret');
        // Un endpoint público no puede aceptar eventos cuando aún no tiene la
        // clave con la que Meta los firma. Fallar cerrado evita que un tercero
        // inyecte conversaciones antes de completar la configuración.
        if ($secret === '') return false;
        if (!$headerSignature || !str_starts_with($headerSignature, 'sha256=')) return false;
        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
        return hash_equals($expected, $headerSignature);
    }
}
