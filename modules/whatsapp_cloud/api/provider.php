<?php
declare(strict_types=1);

/**
 * Proveedor `module_api` de WhatsApp Cloud.
 *
 * `$pdo` lo inyecta ModuleApiRegistry al cargar este archivo. El callable no
 * recibe servicios core ni secretos; solo despacha las lecturas ya normalizadas
 * por helpers.php.
 */

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/includes/whatsapp_api.php';

return static function (array $context) use ($pdo): array {
    $operation = (string) ($context['operation'] ?? '');
    $payload = is_array($context['payload'] ?? null) ? $context['payload'] : [];
    $viewerUserId = (int) ($context['principal']['user_id'] ?? 0);
    if ($viewerUserId <= 0) {
        return ['ok' => false, 'status' => 403, 'message' => 'La API key debe estar asociada a un usuario para usar WhatsApp.'];
    }
    if ($operation === 'send_text' && !is_array(whatsapp_agent_read($pdo, (int) ($payload['conversation_id'] ?? 0), 'wa_conversation', $viewerUserId))) {
        return ['ok' => false, 'status' => 404, 'message' => 'Conversación WhatsApp no disponible para este usuario.'];
    }

    return match ($operation) {
        'list_conversations' => [
            'data' => [
                'model' => 'wa_conversation',
                'items' => whatsapp_agent_list($pdo, $payload + ['model' => 'wa_conversation'], (int) ($payload['limit'] ?? 25), $viewerUserId),
            ],
        ],
        'read_conversation' => whatsapp_provider_read($pdo, (int) ($payload['id'] ?? 0), 'wa_conversation', $viewerUserId),
        'list_contacts' => [
            'data' => [
                'model' => 'wa_contact',
                'items' => whatsapp_agent_list($pdo, $payload + ['model' => 'wa_contact'], (int) ($payload['limit'] ?? 25), $viewerUserId),
            ],
        ],
        'read_contact' => whatsapp_provider_read($pdo, (int) ($payload['id'] ?? 0), 'wa_contact', $viewerUserId),
        'send_text' => whatsapp_provider_send($pdo, $context, $payload, $viewerUserId),
        default => ['ok' => false, 'status' => 404, 'message' => 'Operacion WhatsApp no disponible'],
    };
};

function whatsapp_provider_read(\PDO $pdo, int $id, string $model, int $viewerUserId): array
{
    $item = whatsapp_agent_read($pdo, $id, $model, $viewerUserId);
    if (!is_array($item)) {
        return ['ok' => false, 'status' => 404, 'message' => 'Recurso WhatsApp no encontrado'];
    }
    return ['data' => ['model' => $model, 'item' => $item]];
}

function whatsapp_provider_send(\PDO $pdo, array $context, array $payload, int $viewerUserId): array
{
    $result = wa_send_text_from_conversation($pdo, (int) ($payload['conversation_id'] ?? 0), (string) ($payload['text'] ?? ''), $viewerUserId, (string) ($context['principal']['agent_name'] ?? ''));
    if (($result['ok'] ?? false) === true && is_callable($context['emit_event'] ?? null)) {
        $message = is_array($result['mensaje'] ?? null) ? $result['mensaje'] : [];
        $context['emit_event']('module.whatsapp.message.sent', [
            'conversation_id' => (int) ($message['conversacion_id'] ?? 0),
            'message_id' => (int) ($message['id'] ?? 0),
            'provider_message_id' => (string) ($message['wa_message_id'] ?? ''),
            'status' => (string) ($message['estado'] ?? ''),
        ]);
    }
    return $result;
}
