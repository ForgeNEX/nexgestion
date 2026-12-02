<?php
require_once __DIR__ . '/_guard.php';
$guard = whatsapp_bridge_action_bootstrap(__FILE__, ['whatsapp_bridge.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../../../src/AI/AIEngine.php';
require_once __DIR__ . '/../../../src/Channels/ChannelMessageService.php';

use App\AI\AIEngine;
use App\Channels\ChannelMessageService;

if (!function_exists('wa_reply_json')) {
    function wa_reply_json(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

$clientId = (int) ($_POST['client_id'] ?? 0);
$chatId = trim((string) ($_POST['chat_id'] ?? ''));
$incomingMessage = trim((string) ($_POST['incoming_message'] ?? ''));
$mode = strtolower(trim((string) ($_POST['mode'] ?? 'suggest')));
$replyTextInput = trim((string) ($_POST['reply_text'] ?? ''));
$temperature = (float) ($_POST['temperature'] ?? 0.35);
$temperature = max(0.0, min(1.0, $temperature));

if (!in_array($mode, ['suggest', 'send'], true)) {
    $mode = 'suggest';
}

if ($clientId <= 0 || $chatId === '') {
    wa_reply_json(['ok' => false, 'error' => 'client_id y chat_id son obligatorios.']);
    return;
}
if ($mode === 'suggest' && $incomingMessage === '') {
    wa_reply_json(['ok' => false, 'error' => 'incoming_message es obligatorio para generar borrador.']);
    return;
}
if ($mode === 'send' && $replyTextInput === '') {
    wa_reply_json(['ok' => false, 'error' => 'reply_text es obligatorio para enviar.']);
    return;
}

try {
    $stmtClient = $pdo->prepare('SELECT id, name, phone, email, city, province FROM clients WHERE id = :id LIMIT 1');
    $stmtClient->execute([':id' => $clientId]);
    $client = $stmtClient->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$client) {
        wa_reply_json(['ok' => false, 'error' => 'Cliente no encontrado.']);
        return;
    }

    $stmtHistory = $pdo->prepare('
        SELECT interaction_type, outcome, summary, source, created_at
        FROM crm_interactions
        WHERE client_id = :client_id
        ORDER BY created_at DESC
        LIMIT 12
    ');
    $stmtHistory->execute([':client_id' => $clientId]);
    $historyRows = $stmtHistory->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $settingsStmt = $pdo->prepare("
        SELECT `key`, `value`
        FROM settings
        WHERE `key` IN ('ai_enabled')
    ");
    $settingsStmt->execute();
    $rows = $settingsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $settings = [];
    foreach ($rows as $r) {
        $k = (string) ($r['key'] ?? '');
        $settings[$k] = (string) ($r['value'] ?? '');
    }

    if (($settings['ai_enabled'] ?? '0') !== '1') {
        wa_reply_json(['ok' => false, 'error' => 'IA desactivada en configuración.']);
        return;
    }
    $aiEngine = new AIEngine($pdo);

    $historyText = [];
    foreach ($historyRows as $row) {
        $historyText[] = sprintf(
            '[%s][%s/%s] %s',
            (string) ($row['created_at'] ?? ''),
            (string) ($row['interaction_type'] ?? 'general'),
            (string) ($row['source'] ?? 'manual'),
            trim((string) ($row['summary'] ?? ''))
        );
    }
    $historyBlock = implode("\n", $historyText);
    if ($historyBlock === '') {
        $historyBlock = '(sin historial relevante)';
    }

    $replyText = $replyTextInput;
    $aiModelUsed = '';
    if ($mode === 'suggest') {
        $prompt = "Genera una respuesta de WhatsApp para un cliente en español, breve y profesional.\n"
            . "Reglas:\n"
            . "- máximo 450 caracteres\n"
            . "- no inventes datos\n"
            . "- si falta información, pide un dato concreto\n"
            . "- tono cercano y claro\n\n"
            . "Cliente:\n"
            . json_encode($client, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n"
            . "Mensaje entrante del cliente:\n"
            . $incomingMessage . "\n\n"
            . "Historial CRM relevante:\n"
            . $historyBlock . "\n\n"
            . "Devuelve SOLO el texto final de la respuesta.";

        $aiResult = $aiEngine->chatTask([
            ['role' => 'system', 'content' => 'Eres un agente comercial CRM experto en respuesta por WhatsApp.'],
            ['role' => 'user', 'content' => $prompt],
        ], 'summary', [
            'max_tokens' => 260,
            'temperature' => $temperature,
        ]);

        if (!(bool) ($aiResult['ok'] ?? false)) {
            wa_reply_json(['ok' => false, 'error' => (string) ($aiResult['error'] ?? 'Error IA')]);
            return;
        }
        $replyText = trim((string) ($aiResult['content'] ?? ''));
        if ($replyText === '') {
            wa_reply_json(['ok' => false, 'error' => 'La IA devolvió una respuesta vacía.']);
            return;
        }
        $replyText = mb_substr($replyText, 0, 450, 'UTF-8');
        $aiModelUsed = (string) ($aiResult['meta']['model'] ?? '');
        wa_reply_json([
            'ok' => true,
            'mode' => 'suggest',
            'reply_text' => $replyText,
            'message' => 'Borrador IA generado.',
            'ai_model' => $aiModelUsed,
        ]);
        return;
    }

    $replyText = mb_substr(trim($replyText), 0, 450, 'UTF-8');
    if ($replyText === '') {
        wa_reply_json(['ok' => false, 'error' => 'reply_text vacío tras sanitización.']);
        return;
    }

    $wserverBase = rtrim(trim((string) app_env('WSERVER_INTERNAL_URL', 'http://wserver:3000')), '/');
    $wserverApiKey = trim((string) app_env('WSERVER_API_KEY', ''));
    $sendUrl = $wserverBase . '/api/v1/messages/send-text';
    $payload = json_encode([
        'chat_id' => $chatId,
        'message' => $replyText,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payload)) {
        wa_reply_json(['ok' => false, 'error' => 'No se pudo preparar payload de salida.']);
        return;
    }

    $ch = curl_init($sendUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => array_filter([
            'Content-Type: application/json',
            $wserverApiKey !== '' ? 'X-Api-Key: ' . $wserverApiKey : null,
        ]),
        CURLOPT_POSTFIELDS => $payload,
    ]);
    $rawResp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($rawResp) || $rawResp === '' || $status < 200 || $status >= 300) {
        wa_reply_json([
            'ok' => false,
            'error' => 'No se pudo enviar por wserver.',
            'http_status' => $status,
            'curl_error' => $curlErr,
        ]);
        return;
    }

    $sendResponseDecoded = json_decode($rawResp, true);
    $sendPayload = is_array($sendResponseDecoded) ? $sendResponseDecoded : ['raw' => $rawResp];
    (new ChannelMessageService($pdo))->logMessage(
        'whatsapp',
        'outbound',
        $clientId,
        $chatId,
        '',
        '',
        'text',
        $replyText,
        $sendPayload,
        'sent'
    );

    $stmtLog = $pdo->prepare('
        INSERT INTO crm_interactions (
            client_id, interaction_type, outcome, summary, next_step, next_step_at, source, created_by_user_id
        ) VALUES (
            :client_id, :interaction_type, :outcome, :summary, :next_step, :next_step_at, :source, :created_by_user_id
        )
    ');
    $stmtLog->execute([
        ':client_id' => $clientId,
        ':interaction_type' => 'whatsapp',
        ':outcome' => 'contactado',
        ':summary' => '[WhatsApp outbound AI]' . "\n" . $replyText,
        ':next_step' => json_encode([
            'chat_id' => $chatId,
            'direction' => 'outbound',
            'provider' => 'wserver',
            'ai_model' => $aiModelUsed,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':next_step_at' => null,
        ':source' => 'ai',
        ':created_by_user_id' => isset($current_user_id) ? (int) $current_user_id : null,
    ]);

    wa_reply_json([
        'ok' => true,
        'mode' => 'send',
        'reply_text' => $replyText,
        'provider' => 'wserver',
        'message' => 'Respuesta IA enviada por WhatsApp.',
    ]);
} catch (Throwable $e) {
    error_log('whatsapp reply_ai error: ' . $e->getMessage());
    wa_reply_json(['ok' => false, 'error' => 'Error interno en reply_ai.']);
}
