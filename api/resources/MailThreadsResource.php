<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Application\Service\OutboundEmailService;
use App\Mail\MailMonitoringService;
use App\Mail\EmailAttachmentService;
use App\Mail\MailThreadMutationService;
use PDO;

final class MailThreadsResource
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
    }

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'mailboxes:read');
        $result = $this->monitoring()->listThreads([
            'page' => (int) ($_GET['page'] ?? 1),
            'limit' => (int) ($_GET['limit'] ?? 25),
            'mailbox_id' => (int) ($_GET['mailbox_id'] ?? 0),
            'status' => (string) ($_GET['status'] ?? ''),
            'needs_reply' => $_GET['needs_reply'] ?? null,
            'entity_type' => (string) ($_GET['entity_type'] ?? ''),
            'entity_id' => (int) ($_GET['entity_id'] ?? 0),
            'q' => (string) ($_GET['q'] ?? ''),
        ]);

        Response::json([
            'ok' => true,
            'message' => 'Hilos de correo',
            'data' => $result['items'],
            'count' => count($result['items']),
            'total' => (int) ($result['total'] ?? 0),
            'page' => (int) ($result['page'] ?? 1),
            'pages' => (int) ($result['pages'] ?? 1),
        ]);
    }

    public function show(int $threadId): never
    {
        Auth::requireScope($this->apiKey, 'mailboxes:read');
        if ($threadId <= 0) {
            Response::validation('Error de validación', [['field' => 'id', 'message' => 'thread_id no válido']]);
        }

        $thread = $this->monitoring()->getThreadDetail($threadId);
        if ($thread === null) {
            Response::notFound('Hilo de correo');
        }

        Response::json([
            'ok' => true,
            'message' => 'Hilo de correo',
            'data' => [
                'thread' => $thread,
                'messages' => $this->monitoring()->getThreadMessages($threadId, (int) ($_GET['messages_limit'] ?? 80)),
            ],
        ]);
    }

    public function reply(int $threadId): never
    {
        Auth::requireScope($this->apiKey, 'mailboxes:reply');
        if ($threadId <= 0) {
            Response::validation('Error de validación', [['field' => 'id', 'message' => 'thread_id no válido']]);
        }

        $thread = $this->monitoring()->getThreadDetail($threadId);
        if ($thread === null) {
            Response::notFound('Hilo de correo');
        }

        $messages = $this->monitoring()->getThreadMessages($threadId, 120);
        $contact = $this->monitoring()->getLatestInboundContact($threadId);
        if ($contact === null || ($contact['email'] ?? '') === '') {
            Response::validation('Error de validación', [['field' => 'thread_id', 'message' => 'El hilo no tiene remitente entrante utilizable para responder']]);
        }

        $payload = $this->jsonBody();
        $subject = trim((string) ($payload['subject'] ?? ($thread['subject'] ?? '')));
        if ($subject === '') {
            Response::validation('Error de validación', [['field' => 'subject', 'message' => 'No se pudo resolver el asunto del hilo']]);
        }
        if (!preg_match('/^re:/i', $subject)) {
            $subject = 'Re: ' . $subject;
        }

        $sendPayload = $payload;
        $sendPayload['thread_id'] = $threadId;
        $sendPayload['to_email'] = trim((string) ($payload['to_email'] ?? ($contact['email'] ?? '')));
        $sendPayload['to_name'] = trim((string) ($payload['to_name'] ?? ($contact['name'] ?? '')));
        $sendPayload['subject'] = $subject;
        $sendPayload['source'] = trim((string) ($payload['source'] ?? 'ai')) !== '' ? (string) ($payload['source'] ?? 'ai') : 'ai';
        $sendPayload['in_reply_to'] = trim((string) ($contact['message_id'] ?? ''));
        $sendPayload['references'] = array_values(array_filter(array_map(
            static fn(array $message): string => trim((string) ($message['message_id'] ?? '')),
            $messages
        )));

        $primaryEntityType = strtolower(trim((string) ($thread['primary_entity_type'] ?? '')));
        $primaryEntityId = max(0, (int) ($thread['primary_entity_id'] ?? 0));
        if ($primaryEntityType === 'client') {
            $sendPayload['client_id'] = $primaryEntityId;
        } elseif ($primaryEntityType === 'prospect') {
            $sendPayload['prospect_id'] = $primaryEntityId;
        } elseif (in_array($primaryEntityType, ['proposal', 'budget'], true)) {
            $sendPayload['commercial_document_type'] = $primaryEntityType;
            $sendPayload['commercial_document_id'] = $primaryEntityId;
        }

        $result = (new OutboundEmailService($this->pdo))->send($sendPayload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'No se pudo responder el hilo.');
            if ($status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }

        Response::json([
            'ok' => true,
            'message' => (string) ($result['message'] ?? 'Respuesta enviada.'),
            'data' => [
                'thread' => $this->monitoring()->getThreadDetail($threadId),
                'messages' => $this->monitoring()->getThreadMessages($threadId, 120),
                'reply' => $result['data'] ?? [],
            ],
        ], (int) ($result['status'] ?? 201));
    }

    public function assign(int $threadId): never
    {
        Auth::requireScope($this->apiKey, 'mailboxes:manage');
        if ($threadId <= 0) {
            Response::validation('Error de validación', [['field' => 'id', 'message' => 'thread_id no válido']]);
        }

        $body = $this->jsonBody();
        $result = $this->mutations()->assignThread($threadId, (int) ($body['user_id'] ?? 0));
        $this->respondMutation($result);
    }

    public function link(int $threadId): never
    {
        Auth::requireScope($this->apiKey, 'mailboxes:manage');
        if ($threadId <= 0) {
            Response::validation('Error de validación', [['field' => 'id', 'message' => 'thread_id no válido']]);
        }

        $body = $this->jsonBody();
        $result = $this->mutations()->linkThreadToEntity(
            $threadId,
            (string) ($body['entity_type'] ?? ''),
            (int) ($body['entity_id'] ?? 0)
        );
        $this->respondMutation($result);
    }

    public function convertToTicket(int $threadId): never
    {
        Auth::requireScope($this->apiKey, 'mailboxes:manage');
        Auth::requireScope($this->apiKey, 'tickets:write');
        if ($threadId <= 0) {
            Response::validation('Error de validación', [['field' => 'id', 'message' => 'thread_id no válido']]);
        }

        $result = $this->mutations()->convertThreadToTicket($threadId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondMutation($result);
    }

    public function showAttachment(int $attachmentId): never
    {
        Auth::requireScope($this->apiKey, 'mailboxes:read');
        if ($attachmentId <= 0) {
            Response::validation('Error de validación', [['field' => 'id', 'message' => 'attachment_id no válido']]);
        }

        $service = new EmailAttachmentService($this->pdo);
        $attachment = $service->findById($attachmentId);
        if ($attachment === null) {
            Response::notFound('Adjunto de correo');
        }

        $data = ['attachment' => $attachment];
        if ($this->toBool($_GET['include_content'] ?? null)) {
            $content = $service->loadContent($attachment, (int) ($_GET['max_bytes'] ?? 2097152));
            if ($content === null) {
                Response::validation('El adjunto no se puede embebir por tamaño o disponibilidad.', [['field' => 'include_content', 'message' => 'Adjunto no embebible']]);
            }
            $data['content_base64'] = base64_encode($content);
        }

        Response::json([
            'ok' => true,
            'message' => 'Adjunto de correo',
            'data' => $data,
        ]);
    }

    public function forwardMessage(int $messageId): never
    {
        Auth::requireScope($this->apiKey, 'mailboxes:reply');
        if ($messageId <= 0) {
            Response::validation('Error de validación', [['field' => 'id', 'message' => 'message_id no válido']]);
        }

        $message = $this->monitoring()->getMessageDetail($messageId);
        if ($message === null) {
            Response::notFound('Mensaje de correo');
        }

        $payload = $this->jsonBody();
        $toEmail = trim((string) ($payload['to_email'] ?? ''));
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            Response::validation('Error de validación', [['field' => 'to_email', 'message' => 'to_email es obligatorio y debe ser válido']]);
        }

        $subject = trim((string) ($payload['subject'] ?? trim((string) ($message['subject'] ?? ''))));
        if ($subject === '') {
            $subject = 'Mensaje reenviado';
        }
        if (!preg_match('/^fwd:/i', $subject)) {
            $subject = 'Fwd: ' . $subject;
        }

        $sendPayload = $payload;
        $sendPayload['to_email'] = $toEmail;
        $sendPayload['to_name'] = trim((string) ($payload['to_name'] ?? ''));
        $sendPayload['subject'] = $subject;
        $sendPayload['source'] = trim((string) ($payload['source'] ?? 'ai')) !== '' ? (string) ($payload['source'] ?? 'ai') : 'ai';
        $sendPayload['text_body'] = $this->buildForwardTextBody($message, $payload);
        $sendPayload['html_body'] = $this->buildForwardHtmlBody($message, $payload);
        $sendPayload['attachment_ids'] = $this->resolveForwardAttachmentIds($message, $payload);

        $primaryEntityType = strtolower(trim((string) ($message['primary_entity_type'] ?? '')));
        $primaryEntityId = max(0, (int) ($message['primary_entity_id'] ?? 0));
        if ($primaryEntityType === 'client') {
            $sendPayload['client_id'] = $primaryEntityId;
        } elseif ($primaryEntityType === 'prospect') {
            $sendPayload['prospect_id'] = $primaryEntityId;
        } elseif (in_array($primaryEntityType, ['proposal', 'budget'], true)) {
            $sendPayload['commercial_document_type'] = $primaryEntityType;
            $sendPayload['commercial_document_id'] = $primaryEntityId;
        }

        $result = (new OutboundEmailService($this->pdo))->send($sendPayload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $error = (string) ($result['error'] ?? 'No se pudo reenviar el mensaje.');
            if ($status === 422) {
                Response::validation($error, [['field' => '*', 'message' => $error]]);
            }
            Response::error($error, $status >= 400 ? $status : 400);
        }

        Response::json([
            'ok' => true,
            'message' => (string) ($result['message'] ?? 'Mensaje reenviado.'),
            'data' => [
                'source_message' => $message,
                'forward' => $result['data'] ?? [],
            ],
        ], (int) ($result['status'] ?? 201));
    }

    private function monitoring(): MailMonitoringService
    {
        return new MailMonitoringService($this->pdo);
    }

    private function mutations(): MailThreadMutationService
    {
        return new MailThreadMutationService($this->pdo);
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return $_POST ?: [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ($_POST ?: []);
    }

    private function respondMutation(array $result): never
    {
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'No se pudo completar la operación.');
            if ($status === 404) {
                Response::notFound('Hilo de correo');
            }
            if ($status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }

        Response::json([
            'ok' => true,
            'message' => (string) ($result['message'] ?? 'Operación completada.'),
            'data' => $result['data'] ?? [],
        ], (int) ($result['status'] ?? 200));
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on', 'si'], true);
    }

    private function resolveForwardAttachmentIds(array $message, array $payload): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn($value): int => max(0, (int) $value),
            (array) ($payload['attachment_ids'] ?? [])
        ))));

        if (!$this->toBool($payload['include_original_attachments'] ?? true)) {
            return $ids;
        }

        foreach ((array) ($message['attachments'] ?? []) as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }
            $attachmentId = max(0, (int) ($attachment['id'] ?? 0));
            if ($attachmentId > 0) {
                $ids[] = $attachmentId;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    private function buildForwardTextBody(array $message, array $payload): string
    {
        $intro = trim((string) ($payload['text_body'] ?? $payload['body'] ?? ''));
        $parts = [];
        if ($intro !== '') {
            $parts[] = $intro;
            $parts[] = '';
        }

        $parts[] = '---------- Mensaje reenviado ----------';
        $parts[] = 'De: ' . trim((string) ($message['from_name'] ?? '')) . ($this->forwardHasFromEmail($message) ? ' <' . trim((string) ($message['from_email'] ?? '')) . '>' : '');
        $parts[] = 'Fecha: ' . trim((string) ($message['received_at'] ?? $message['sent_at'] ?? ''));
        $parts[] = 'Asunto: ' . trim((string) ($message['subject'] ?? ''));
        $parts[] = 'Para: ' . $this->forwardRecipientsLabel((array) ($message['to'] ?? []));
        $parts[] = '';
        $parts[] = trim((string) ($message['text_body'] ?? strip_tags((string) ($message['html_body'] ?? ''))));

        return trim(implode("\n", $parts));
    }

    private function buildForwardHtmlBody(array $message, array $payload): string
    {
        $intro = trim((string) ($payload['html_body'] ?? ''));
        if ($intro === '') {
            $textIntro = trim((string) ($payload['text_body'] ?? $payload['body'] ?? ''));
            $intro = $textIntro !== '' ? nl2br(htmlspecialchars($textIntro, ENT_QUOTES, 'UTF-8')) : '';
        }

        $originalHtml = trim((string) ($message['html_body'] ?? ''));
        if ($originalHtml === '') {
            $originalHtml = nl2br(htmlspecialchars(trim((string) ($message['text_body'] ?? '')), ENT_QUOTES, 'UTF-8'));
        }

        $meta = [
            'De: ' . htmlspecialchars(trim((string) ($message['from_name'] ?? '')), ENT_QUOTES, 'UTF-8')
                . ($this->forwardHasFromEmail($message) ? ' &lt;' . htmlspecialchars(trim((string) ($message['from_email'] ?? '')), ENT_QUOTES, 'UTF-8') . '&gt;' : ''),
            'Fecha: ' . htmlspecialchars(trim((string) ($message['received_at'] ?? $message['sent_at'] ?? '')), ENT_QUOTES, 'UTF-8'),
            'Asunto: ' . htmlspecialchars(trim((string) ($message['subject'] ?? '')), ENT_QUOTES, 'UTF-8'),
            'Para: ' . htmlspecialchars($this->forwardRecipientsLabel((array) ($message['to'] ?? [])), ENT_QUOTES, 'UTF-8'),
        ];

        $html = '';
        if ($intro !== '') {
            $html .= '<div>' . $intro . '</div><br>';
        }
        $html .= '<div style="border-top:1px solid #d7dbe7;padding-top:12px">';
        $html .= '<strong>Mensaje reenviado</strong><br>';
        $html .= implode('<br>', $meta);
        $html .= '<br><br>' . $originalHtml;
        $html .= '</div>';

        return $html;
    }

    private function forwardRecipientsLabel(array $recipients): string
    {
        $labels = [];
        foreach ($recipients as $recipient) {
            if (!is_array($recipient)) {
                continue;
            }
            $email = trim((string) ($recipient['email'] ?? ''));
            $name = trim((string) ($recipient['name'] ?? ''));
            if ($email === '' && $name === '') {
                continue;
            }
            $labels[] = $name !== '' && $email !== '' ? ($name . ' <' . $email . '>') : ($email !== '' ? $email : $name);
        }

        return $labels !== [] ? implode(', ', $labels) : '';
    }

    private function forwardHasFromEmail(array $message): bool
    {
        return trim((string) ($message['from_email'] ?? '')) !== '';
    }
}
