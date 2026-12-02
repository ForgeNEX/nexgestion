<?php
declare(strict_types=1);

namespace App\Application\Service;

use App\Mail\EmailLinkingService;
use App\Mail\EmailAttachmentService;
use App\Mail\EmailMessageService;
use App\Mail\EmailThreadService;
use App\Mail\MailboxConfigService;
use PDO;

require_once __DIR__ . '/../../Mail/smtp_mailer.php';

final class OutboundEmailService
{
    private const MAX_REPLY_ATTACHMENTS = 8;
    private const MAX_REPLY_ATTACHMENT_BYTES = 15728640;
    private const MAX_REPLY_ATTACHMENTS_TOTAL_BYTES = 26214400;
    /** @var array<string, bool> */
    private const BLOCKED_ATTACHMENT_EXTENSIONS = [
        'exe' => true,
        'msi' => true,
        'bat' => true,
        'cmd' => true,
        'com' => true,
        'scr' => true,
        'pif' => true,
        'ps1' => true,
        'psm1' => true,
        'psd1' => true,
        'vbs' => true,
        'vbe' => true,
        'js' => true,
        'jse' => true,
        'jar' => true,
        'reg' => true,
        'dll' => true,
        'apk' => true,
        'sh' => true,
    ];
    /** @var array<string, bool> */
    private const BLOCKED_ATTACHMENT_MIME_TYPES = [
        'application/x-msdownload' => true,
        'application/x-dosexec' => true,
        'application/x-msdos-program' => true,
        'application/x-msi' => true,
        'application/x-bat' => true,
        'application/x-powershell' => true,
        'text/javascript' => true,
        'application/javascript' => true,
        'application/x-javascript' => true,
        'application/java-archive' => true,
        'application/x-sh' => true,
        'text/x-shellscript' => true,
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function listLogs(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $limit = min(100, max(1, (int) ($filters['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;
        $clientId = max(0, (int) ($filters['client_id'] ?? 0));
        $prospectId = max(0, (int) ($filters['prospect_id'] ?? 0));
        $documentId = max(0, (int) ($filters['commercial_document_id'] ?? 0));
        $documentType = strtolower(trim((string) ($filters['commercial_document_type'] ?? '')));
        $source = strtolower(trim((string) ($filters['source'] ?? '')));
        $search = trim((string) ($filters['q'] ?? ''));

        $where = ['1=1'];
        $params = [];
        if ($clientId > 0) {
            $where[] = 'l.client_id = :client_id';
            $params[':client_id'] = $clientId;
        }
        if ($prospectId > 0) {
            $where[] = 'l.prospect_id = :prospect_id';
            $params[':prospect_id'] = $prospectId;
        }
        if ($documentId > 0) {
            $where[] = 'l.commercial_document_id = :commercial_document_id';
            $params[':commercial_document_id'] = $documentId;
        }
        if (in_array($documentType, ['proposal', 'budget'], true)) {
            $where[] = 'l.commercial_document_type = :commercial_document_type';
            $params[':commercial_document_type'] = $documentType;
        }
        if (in_array($source, ['manual', 'ai', 'sistema'], true)) {
            $where[] = 'l.source = :source';
            $params[':source'] = $source;
        }
        if ($search !== '') {
            $where[] = '(LOWER(COALESCE(l.to_email, \'\')) LIKE LOWER(:q) OR LOWER(COALESCE(l.subject, \'\')) LIKE LOWER(:q) OR LOWER(COALESCE(l.summary, \'\')) LIKE LOWER(:q))';
            $params[':q'] = '%' . $search . '%';
        }

        $whereSql = implode(' AND ', $where);
        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM outbound_email_logs l WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT l.*
            FROM outbound_email_logs l
            WHERE {$whereSql}
            ORDER BY l.created_at DESC, l.id DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $items[] = $this->decorateLogRow($row);
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil(max(1, $total) / $limit)),
        ];
    }

    public function showLog(int $logId): array
    {
        if ($logId <= 0) {
            return $this->error('Registro de correo no válido.', 422);
        }

        $stmt = $this->pdo->prepare('SELECT * FROM outbound_email_logs WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $logId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return $this->error('Registro de correo no encontrado.', 404);
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Registro de correo',
            'data' => $this->decorateLogRow($row),
        ];
    }

    public function send(array $payload, int $actorUserId = 0): array
    {
        $toEmail = trim((string) ($payload['to_email'] ?? ''));
        $toName = trim((string) ($payload['to_name'] ?? ''));
        $subject = trim((string) ($payload['subject'] ?? ''));
        $textBody = trim((string) ($payload['text_body'] ?? $payload['body'] ?? ''));
        $htmlBody = isset($payload['html_body']) ? trim((string) $payload['html_body']) : '';
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        $commercialDocumentType = strtolower(trim((string) ($payload['commercial_document_type'] ?? '')));
        $commercialDocumentId = max(0, (int) ($payload['commercial_document_id'] ?? 0));
        $source = strtolower(trim((string) ($payload['source'] ?? 'manual')));
        $summary = trim((string) ($payload['summary'] ?? ''));
        $logAsInteraction = $this->isTruthy($payload['log_as_interaction'] ?? ($clientId > 0 || $prospectId > 0));
        $attachmentNormalization = $this->normalizeOutgoingAttachments($payload, $actorUserId);
        if (!($attachmentNormalization['ok'] ?? false)) {
            return $this->error((string) ($attachmentNormalization['error'] ?? 'Adjuntos no válidos.'), (int) ($attachmentNormalization['status'] ?? 422));
        }
        $attachments = is_array($attachmentNormalization['attachments'] ?? null) ? $attachmentNormalization['attachments'] : [];
        $warnings = [];
        $threadId = max(0, (int) ($payload['thread_id'] ?? 0));
        $inReplyTo = trim((string) ($payload['in_reply_to'] ?? ''));
        $references = is_array($payload['references'] ?? null) ? array_values($payload['references']) : [];
        $smtpHeaders = [];
        if ($inReplyTo !== '') {
            $smtpHeaders['In-Reply-To'] = $inReplyTo;
        }
        if ($references !== []) {
            $smtpHeaders['References'] = trim(implode(' ', array_filter(array_map(static fn($value): string => trim((string) $value), $references))));
        }

        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return $this->error('to_email es obligatorio y debe ser válido.', 422);
        }
        if ($subject === '') {
            return $this->error('subject es obligatorio.', 422);
        }
        if ($textBody === '' && $htmlBody === '') {
            return $this->error('Debes indicar text_body, body o html_body.', 422);
        }
        if ($clientId > 0 && $prospectId > 0) {
            return $this->error('No puedes vincular el mismo correo a cliente y prospecto a la vez.', 422);
        }
        if ($commercialDocumentType !== '' && !in_array($commercialDocumentType, ['proposal', 'budget'], true)) {
            return $this->error('commercial_document_type debe ser proposal o budget.', 422);
        }
        if ($source === '' || (!in_array($source, ['manual', 'ai', 'sistema'], true) && !str_starts_with($source, 'agent'))) {
            $source = 'manual';
        }

        if ($textBody === '' && $htmlBody !== '') {
            $textBody = trim(strip_tags($htmlBody));
        }
        if ($htmlBody === '') {
            $htmlBody = nl2br(htmlspecialchars($textBody, ENT_QUOTES, 'UTF-8'));
        }

        $approvalMeta = $this->buildApprovalMeta($payload, $actorUserId);
        $storedHeaders = $smtpHeaders;
        if ($approvalMeta !== []) {
            $storedHeaders['_crm'] = [
                'approval' => $approvalMeta,
            ];
        }

        $sendResult = smtp_mailer_send(
            $this->pdo,
            $toEmail,
            $subject,
            $textBody,
            $htmlBody,
            $toName !== '' ? $toName : null,
            ['attachments' => $attachments, 'headers' => $smtpHeaders]
        );

        if (!($sendResult['ok'] ?? false)) {
            return $this->error((string) ($sendResult['error'] ?? 'No se pudo enviar el correo.'), 422);
        }

        $interactionSummary = $summary !== '' ? $summary : 'Correo enviado: ' . $subject;
        $interactionLogged = false;
        $interactionId = 0;
        if ($logAsInteraction && ($clientId > 0 || $prospectId > 0)) {
            $interactionPayload = [
                'interaction_type' => 'email',
                'outcome' => 'contactado',
                'summary' => $interactionSummary,
                'source' => $source,
            ];

            $logResult = $clientId > 0
                ? (new ClientService($this->pdo))->addInteraction($clientId, $interactionPayload, $actorUserId)
                : (new ProspectService($this->pdo))->addInteraction($prospectId, $interactionPayload, $actorUserId);

            if (!($logResult['ok'] ?? false)) {
                $warnings[] = 'El correo se envió, pero no se pudo registrar la interacción en el CRM.';
            } else {
                $interactionLogged = true;
                $interactionId = max(0, (int) (($logResult['data']['interaction_id'] ?? 0)));
            }
        }

        $logId = $this->storeLog([
            'group_id' => $this->actorGroupId($actorUserId),
            'client_id' => $clientId,
            'prospect_id' => $prospectId,
            'commercial_document_type' => $commercialDocumentType !== '' ? $commercialDocumentType : null,
            'commercial_document_id' => $commercialDocumentId > 0 ? $commercialDocumentId : null,
            'to_email' => $toEmail,
            'to_name' => $toName !== '' ? $toName : null,
            'subject' => $subject,
            'text_body' => $textBody,
            'html_body' => $htmlBody,
            'source' => $source,
            'summary' => $interactionSummary,
            'interaction_logged' => $interactionLogged ? 1 : 0,
            'warnings_json' => $warnings !== [] ? json_encode($warnings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'actor_user_id' => max(0, $actorUserId),
        ]);

        $threadMessageResult = $this->storeThreadMessage([
            'group_id' => $this->actorGroupId($actorUserId),
            'thread_id' => $threadId,
            'message_id' => (string) ($sendResult['message_id'] ?? ''),
            'in_reply_to' => $inReplyTo,
            'references' => $references,
            'references_raw' => $smtpHeaders['References'] ?? '',
            'to_email' => $toEmail,
            'to_name' => $toName,
            'subject' => $subject,
            'text_body' => $textBody,
            'html_body' => $htmlBody,
            'source' => $source,
            'client_id' => $clientId,
            'prospect_id' => $prospectId,
            'commercial_document_type' => $commercialDocumentType,
            'commercial_document_id' => $commercialDocumentId,
            'actor_user_id' => $actorUserId,
            'outbound_log_id' => $logId,
            'sent_at' => date('Y-m-d H:i:s'),
            'headers' => $storedHeaders,
        ]);

        if ($interactionId > 0 && ($threadMessageResult['message_id'] ?? 0) > 0) {
            $sourceAttached = (new ProfileActivityService($this->pdo))->attachInteractionSource($interactionId, [
                'source_entity_type' => 'mail_message',
                'source_entity_id' => (int) ($threadMessageResult['message_id'] ?? 0),
                'source_parent_type' => 'mail_thread',
                'source_parent_id' => (int) ($threadMessageResult['thread_id'] ?? 0),
                'source_ref' => (string) ($sendResult['message_id'] ?? ''),
            ]);
            if (!$sourceAttached) {
                $warnings[] = 'El correo quedó registrado, pero no se pudo enlazar su origen en la interacción del perfil.';
            }
        }

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Correo enviado.',
            'data' => [
                'log_id' => $logId > 0 ? $logId : null,
                'to_email' => $toEmail,
                'to_name' => $toName,
                'subject' => $subject,
                'client_id' => $clientId > 0 ? $clientId : null,
                'prospect_id' => $prospectId > 0 ? $prospectId : null,
                'commercial_document_type' => $commercialDocumentType !== '' ? $commercialDocumentType : null,
                'commercial_document_id' => $commercialDocumentId > 0 ? $commercialDocumentId : null,
                'thread_id' => max(0, (int) ($threadMessageResult['thread_id'] ?? 0)) > 0 ? (int) ($threadMessageResult['thread_id'] ?? 0) : null,
                'message_record_id' => max(0, (int) ($threadMessageResult['message_id'] ?? 0)) > 0 ? (int) ($threadMessageResult['message_id'] ?? 0) : null,
                'message_id' => (string) ($sendResult['message_id'] ?? ''),
                'logged_as_interaction' => $interactionLogged,
                'warnings' => $warnings,
                '_canonical_url' => $logId > 0 ? '/api/v1/emails/logs/' . $logId : '/api/v1/emails/send',
                '_ui_visible_in' => ['clientes', 'prospectos', 'propuestas_presupuestos'],
            ],
        ];
    }

    public function queue(array $payload, int $actorUserId = 0): array
    {
        require_once dirname(__DIR__, 2) . '/Mail/smtp_mailer.php';

        $toEmail = strtolower(trim((string) ($payload['to_email'] ?? '')));
        $toName = trim((string) ($payload['to_name'] ?? ''));
        $subject = trim((string) ($payload['subject'] ?? ''));
        $textBody = trim((string) ($payload['text_body'] ?? ($payload['body'] ?? '')));
        $htmlBody = trim((string) ($payload['html_body'] ?? ''));
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        $commercialDocumentType = strtolower(trim((string) ($payload['commercial_document_type'] ?? '')));
        $commercialDocumentId = max(0, (int) ($payload['commercial_document_id'] ?? 0));
        $source = strtolower(trim((string) ($payload['source'] ?? 'manual')));
        $summary = trim((string) ($payload['summary'] ?? ''));
        $logAsInteraction = $this->isTruthy($payload['log_as_interaction'] ?? ($clientId > 0 || $prospectId > 0));
        $attachmentNormalization = $this->normalizeOutgoingAttachments($payload, $actorUserId);
        if (!($attachmentNormalization['ok'] ?? false)) {
            return $this->error((string) ($attachmentNormalization['error'] ?? 'Adjuntos no válidos.'), (int) ($attachmentNormalization['status'] ?? 422));
        }
        $attachments = is_array($attachmentNormalization['attachments'] ?? null) ? $attachmentNormalization['attachments'] : [];
        $warnings = [];

        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return $this->error('to_email es obligatorio y debe ser válido.', 422);
        }
        if ($subject === '') {
            return $this->error('subject es obligatorio.', 422);
        }
        if ($textBody === '' && $htmlBody === '') {
            return $this->error('Debes indicar text_body, body o html_body.', 422);
        }
        if ($clientId > 0 && $prospectId > 0) {
            return $this->error('No puedes vincular el mismo correo a cliente y prospecto a la vez.', 422);
        }
        if ($commercialDocumentType !== '' && !in_array($commercialDocumentType, ['proposal', 'budget'], true)) {
            return $this->error('commercial_document_type debe ser proposal o budget.', 422);
        }
        if (!in_array($source, ['manual', 'ai', 'sistema'], true) && !str_starts_with($source, 'agent')) {
            $source = 'manual';
        }

        if ($textBody === '' && $htmlBody !== '') {
            $textBody = trim(strip_tags($htmlBody));
        }
        if ($htmlBody === '') {
            $htmlBody = nl2br(htmlspecialchars($textBody, ENT_QUOTES, 'UTF-8'));
        }

        $interactionSummary = $summary !== '' ? $summary : 'Correo enviado: ' . $subject;
        $interactionLogged = false;
        if ($logAsInteraction && ($clientId > 0 || $prospectId > 0)) {
            $interactionPayload = [
                'interaction_type' => 'email',
                'outcome' => 'contactado',
                'summary' => $interactionSummary,
                'source' => $source,
            ];

            $logResult = $clientId > 0
                ? (new ClientService($this->pdo))->addInteraction($clientId, $interactionPayload, $actorUserId)
                : (new ProspectService($this->pdo))->addInteraction($prospectId, $interactionPayload, $actorUserId);

            if (!($logResult['ok'] ?? false)) {
                $warnings[] = 'El correo se enviará directamente, pero no se pudo registrar la interacción en el CRM.';
            } else {
                $interactionLogged = true;
            }
        }

        $logId = $this->storeLog([
            'group_id' => $this->actorGroupId($actorUserId),
            'client_id' => $clientId,
            'prospect_id' => $prospectId,
            'commercial_document_type' => $commercialDocumentType !== '' ? $commercialDocumentType : null,
            'commercial_document_id' => $commercialDocumentId > 0 ? $commercialDocumentId : null,
            'to_email' => $toEmail,
            'to_name' => $toName !== '' ? $toName : null,
            'subject' => $subject,
            'text_body' => $textBody,
            'html_body' => $htmlBody,
            'source' => $source,
            'summary' => $interactionSummary,
            'interaction_logged' => $interactionLogged ? 1 : 0,
            'warnings_json' => $warnings !== [] ? json_encode($warnings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'actor_user_id' => max(0, $actorUserId),
        ]);

        $cleanupPaths = [];
        foreach ($attachments as $attachment) {
            $path = trim((string) ($attachment['path'] ?? ''));
            if ($path !== '') {
                $cleanupPaths[] = $path;
            }
        }

        $queueResult = smtp_mailer_transactional_send(
            $this->pdo,
            $toEmail,
            $subject,
            $textBody,
            $htmlBody,
            $toName !== '' ? $toName : null,
            [
                'attachments' => $attachments,
                'cleanup_paths' => array_values(array_unique($cleanupPaths)),
            ],
            0,
            'email',
            1
        );

        if (!($queueResult['ok'] ?? false)) {
            foreach ($cleanupPaths as $path) {
                if ($path !== '' && is_file($path)) {
                    @unlink($path);
                }
            }
            return $this->error((string) ($queueResult['error'] ?? 'No se pudo encolar el correo.'), 422);
        }

        return [
            'ok' => true,
            'status' => 202,
            'message' => 'Correo en cola.',
            'data' => [
                'log_id' => $logId > 0 ? $logId : null,
                'job_id' => max(0, (int) ($queueResult['job_id'] ?? 0)) ?: null,
                'queue' => (string) ($queueResult['queue'] ?? 'email'),
                'to_email' => $toEmail,
                'to_name' => $toName,
                'subject' => $subject,
                'client_id' => $clientId > 0 ? $clientId : null,
                'prospect_id' => $prospectId > 0 ? $prospectId : null,
                'commercial_document_type' => $commercialDocumentType !== '' ? $commercialDocumentType : null,
                'commercial_document_id' => $commercialDocumentId > 0 ? $commercialDocumentId : null,
                'logged_as_interaction' => $interactionLogged,
                'warnings' => $warnings,
                '_canonical_url' => $logId > 0 ? '/api/v1/emails/logs/' . $logId : '/api/v1/emails/send',
                '_ui_visible_in' => ['clientes', 'prospectos', 'propuestas_presupuestos'],
            ],
        ];
    }

    private function isTruthy(mixed $value): bool
    {
        return in_array($value, [1, '1', true, 'true', 'yes', 'on'], true);
    }

    private function buildApprovalMeta(array $payload, int $actorUserId): array
    {
        $approvalRequired = $this->isTruthy($payload['approval_required'] ?? false);
        $approvalMode = strtolower(trim((string) ($payload['approval_mode'] ?? '')));
        $reviewNote = trim((string) ($payload['draft_review_note'] ?? ''));
        $draftSummary = trim((string) ($payload['draft_summary_short'] ?? ''));
        $draftRationale = trim((string) ($payload['draft_rationale'] ?? ''));
        $draftProvider = trim((string) ($payload['draft_provider'] ?? ''));
        $draftModel = trim((string) ($payload['draft_model'] ?? ''));
        $draftGeneratedBy = trim((string) ($payload['draft_generated_by'] ?? ''));
        $riskFlags = is_array($payload['draft_risk_flags'] ?? null)
            ? array_values(array_filter(array_map(static fn($value): string => trim((string) $value), $payload['draft_risk_flags'])))
            : [];

        if (!$approvalRequired && $approvalMode === '' && $reviewNote === '' && $draftSummary === '' && $draftRationale === '' && $draftProvider === '' && $draftModel === '' && $draftGeneratedBy === '' && $riskFlags === []) {
            return [];
        }

        $approvedByUserId = max(0, (int) ($payload['approved_by_user_id'] ?? $actorUserId));
        $approvedAt = trim((string) ($payload['approved_at'] ?? ''));
        if ($approvedAt === '') {
            $approvedAt = date('Y-m-d H:i:s');
        }

        return [
            'required' => $approvalRequired,
            'mode' => $approvalMode !== '' ? $approvalMode : 'human',
            'approved_by_user_id' => $approvedByUserId > 0 ? $approvedByUserId : null,
            'approved_by_label' => $approvedByUserId > 0 ? $this->actorUserLabel($approvedByUserId) : '',
            'approved_at' => $approvedAt,
            'draft_generated_by' => $draftGeneratedBy !== '' ? $draftGeneratedBy : 'ia',
            'draft_provider' => $draftProvider,
            'draft_model' => $draftModel,
            'draft_summary_short' => $draftSummary,
            'draft_rationale' => $draftRationale,
            'draft_review_note' => $reviewNote,
            'risk_flags' => array_slice($riskFlags, 0, 8),
        ];
    }

    private function actorGroupId(int $actorUserId): int
    {
        if ($actorUserId <= 0) {
            return 0;
        }
        $stmt = $this->pdo->prepare('SELECT group_id FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $actorUserId]);
        return max(0, (int) $stmt->fetchColumn());
    }

    private function actorUserLabel(int $actorUserId): string
    {
        if ($actorUserId <= 0) {
            return '';
        }

        $stmt = $this->pdo->prepare('SELECT COALESCE(NULLIF(TRIM(name), \'\'), NULLIF(TRIM(username), \'\'), CONCAT(\'Usuario #\', id)) FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $actorUserId]);
        return trim((string) $stmt->fetchColumn());
    }

    private function storeLog(array $payload): int
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO outbound_email_logs (
                    group_id, client_id, prospect_id, commercial_document_type, commercial_document_id,
                    to_email, to_name, subject, text_body, html_body, source, summary,
                    interaction_logged, warnings_json, actor_user_id, created_at
                ) VALUES (
                    :group_id, :client_id, :prospect_id, :commercial_document_type, :commercial_document_id,
                    :to_email, :to_name, :subject, :text_body, :html_body, :source, :summary,
                    :interaction_logged, :warnings_json, :actor_user_id, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':group_id' => max(0, (int) ($payload['group_id'] ?? 0)),
                ':client_id' => max(0, (int) ($payload['client_id'] ?? 0)) ?: null,
                ':prospect_id' => max(0, (int) ($payload['prospect_id'] ?? 0)) ?: null,
                ':commercial_document_type' => $payload['commercial_document_type'] ?? null,
                ':commercial_document_id' => max(0, (int) ($payload['commercial_document_id'] ?? 0)) ?: null,
                ':to_email' => (string) ($payload['to_email'] ?? ''),
                ':to_name' => $payload['to_name'] ?? null,
                ':subject' => (string) ($payload['subject'] ?? ''),
                ':text_body' => (string) ($payload['text_body'] ?? ''),
                ':html_body' => $payload['html_body'] ?? null,
                ':source' => (string) ($payload['source'] ?? 'manual'),
                ':summary' => $payload['summary'] ?? null,
                ':interaction_logged' => max(0, (int) ($payload['interaction_logged'] ?? 0)),
                ':warnings_json' => $payload['warnings_json'] ?? null,
                ':actor_user_id' => max(0, (int) ($payload['actor_user_id'] ?? 0)),
            ]);
            return (int) $this->pdo->lastInsertId();
        } catch (\Throwable) {
            return 0;
        }
    }

    private function storeThreadMessage(array $payload): array
    {
        try {
            $threadService = new EmailThreadService($this->pdo);
            $linkingService = new EmailLinkingService($this->pdo);
            $messageService = new EmailMessageService($this->pdo, $threadService, $linkingService);
            $mailboxConfig = new MailboxConfigService($this->pdo);
            $mailbox = $mailboxConfig->ensureDefaultMailboxFromLegacySettings();
            $result = $messageService->storeMessage([
                'group_id' => max(0, (int) ($payload['group_id'] ?? 0)),
                'mailbox_id' => max(0, (int) ($mailbox['id'] ?? 0)),
                'thread_id' => max(0, (int) ($payload['thread_id'] ?? 0)),
                'direction' => 'outbound',
                'source' => (string) ($payload['source'] ?? 'manual'),
                'message_id' => (string) ($payload['message_id'] ?? ''),
                'in_reply_to' => (string) ($payload['in_reply_to'] ?? ''),
                'references' => is_array($payload['references'] ?? null) ? $payload['references'] : [],
                'references_raw' => (string) ($payload['references_raw'] ?? ''),
                'from_email' => (string) (smtp_mailer_load_settings($this->pdo)['from_email'] ?? ''),
                'from_name' => (string) (smtp_mailer_load_settings($this->pdo)['from_name'] ?? ''),
                'to' => [[
                    'email' => (string) ($payload['to_email'] ?? ''),
                    'name' => (string) ($payload['to_name'] ?? ''),
                ]],
                'subject' => (string) ($payload['subject'] ?? ''),
                'text_body' => (string) ($payload['text_body'] ?? ''),
                'html_body' => (string) ($payload['html_body'] ?? ''),
                'headers' => $payload['headers'] ?? [],
                'sent_at' => (string) ($payload['sent_at'] ?? date('Y-m-d H:i:s')),
                'actor_user_id' => max(0, (int) ($payload['actor_user_id'] ?? 0)),
                'outbound_log_id' => max(0, (int) ($payload['outbound_log_id'] ?? 0)),
                'client_id' => max(0, (int) ($payload['client_id'] ?? 0)),
                'prospect_id' => max(0, (int) ($payload['prospect_id'] ?? 0)),
                'commercial_document_type' => (string) ($payload['commercial_document_type'] ?? ''),
                'commercial_document_id' => max(0, (int) ($payload['commercial_document_id'] ?? 0)),
            ]);

            if (!empty($result['created_message']) && is_array($payload['attachments'] ?? null) && ($payload['attachments'] ?? []) !== []) {
                (new EmailAttachmentService($this->pdo))->storeForMessage(
                    max(0, (int) ($payload['group_id'] ?? 0)),
                    max(0, (int) ($mailbox['id'] ?? 0)),
                    max(0, (int) ($result['thread_id'] ?? 0)),
                    max(0, (int) ($result['message_id'] ?? 0)),
                    $payload['attachments'],
                    'outbound',
                    max(0, (int) ($payload['actor_user_id'] ?? 0))
                );
            }

            return [
                'thread_id' => max(0, (int) ($result['thread_id'] ?? 0)),
                'message_id' => max(0, (int) ($result['message_id'] ?? 0)),
            ];
        } catch (\Throwable) {
            return ['thread_id' => 0, 'message_id' => 0];
        }
    }

    private function decorateLogRow(array $row): array
    {
        $logId = (int) ($row['id'] ?? 0);
        $warnings = json_decode((string) ($row['warnings_json'] ?? ''), true);
        return [
            'id' => $logId,
            'group_id' => isset($row['group_id']) ? (int) $row['group_id'] : 0,
            'client_id' => isset($row['client_id']) ? (int) $row['client_id'] : null,
            'prospect_id' => isset($row['prospect_id']) ? (int) $row['prospect_id'] : null,
            'commercial_document_type' => (string) ($row['commercial_document_type'] ?? ''),
            'commercial_document_id' => isset($row['commercial_document_id']) ? (int) $row['commercial_document_id'] : null,
            'to_email' => (string) ($row['to_email'] ?? ''),
            'to_name' => (string) ($row['to_name'] ?? ''),
            'subject' => (string) ($row['subject'] ?? ''),
            'text_body' => (string) ($row['text_body'] ?? ''),
            'html_body' => (string) ($row['html_body'] ?? ''),
            'source' => (string) ($row['source'] ?? 'manual'),
            'summary' => (string) ($row['summary'] ?? ''),
            'interaction_logged' => ((int) ($row['interaction_logged'] ?? 0)) === 1,
            'warnings' => is_array($warnings) ? array_values($warnings) : [],
            'actor_user_id' => isset($row['actor_user_id']) ? (int) $row['actor_user_id'] : 0,
            'created_at' => (string) ($row['created_at'] ?? ''),
            '_canonical_url' => '/api/v1/emails/logs/' . $logId,
            '_preview_url' => isset($row['commercial_document_id'], $row['commercial_document_type']) && (int) $row['commercial_document_id'] > 0
                ? '/router.php?view=propuestas_presupuestos'
                : null,
            '_ui_visible_in' => ['clientes', 'prospectos', 'propuestas_presupuestos'],
        ];
    }

    private function error(string $message, int $status): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'error' => $message,
        ];
    }

    private function normalizeOutgoingAttachments(array $payload, int $actorUserId): array
    {
        $attachments = [];
        $totalBytes = 0;

        foreach ((array) ($payload['attachments'] ?? []) as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }
            $normalized = $this->normalizeDirectAttachment($attachment);
            if (is_array($normalized) && !empty($normalized['_error'])) {
                return $this->error((string) $normalized['_error'], 422);
            }
            if ($normalized === null) {
                continue;
            }
            $size = max(0, (int) ($normalized['size'] ?? 0));
            if ($size <= 0 || $size > self::MAX_REPLY_ATTACHMENT_BYTES) {
                return $this->error('Uno de los adjuntos supera el límite permitido de 15 MB.', 422);
            }
            $attachments[] = $normalized;
            $totalBytes += $size;
        }

        $groupId = $this->actorGroupId($actorUserId);
        $attachmentIds = array_values(array_unique(array_filter(array_map(
            static fn($value): int => max(0, (int) $value),
            (array) ($payload['attachment_ids'] ?? [])
        ))));
        foreach ($attachmentIds as $attachmentId) {
            $resolved = $this->normalizeStoredAttachmentReference($attachmentId, $groupId);
            if (!($resolved['ok'] ?? false)) {
                return $resolved;
            }
            $normalized = $resolved['attachment'] ?? null;
            if (!is_array($normalized)) {
                continue;
            }
            $size = max(0, (int) ($normalized['size'] ?? 0));
            $attachments[] = $normalized;
            $totalBytes += $size;
        }

        if (count($attachments) > self::MAX_REPLY_ATTACHMENTS) {
            return $this->error('No se permiten más de 8 adjuntos por envío.', 422);
        }
        if ($totalBytes > self::MAX_REPLY_ATTACHMENTS_TOTAL_BYTES) {
            return $this->error('El total de adjuntos supera el límite permitido de 25 MB.', 422);
        }

        return [
            'ok' => true,
            'attachments' => $attachments,
        ];
    }

    private function normalizeDirectAttachment(array $attachment): ?array
    {
        $path = trim((string) ($attachment['path'] ?? ''));
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return null;
        }

        $name = trim((string) ($attachment['name'] ?? basename($path)));
        if ($name === '') {
            $name = basename($path);
        }

        $mime = trim((string) ($attachment['mime'] ?? ''));
        if ($mime === '') {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = trim((string) $finfo->file($path));
        }

        if (!$this->isOutgoingAttachmentAllowed($name, $mime)) {
            return ['_error' => 'Uno de los adjuntos está bloqueado por política de seguridad.'];
        }

        return [
            'path' => $path,
            'name' => $name !== '' ? $name : 'adjunto.bin',
            'mime' => $mime !== '' ? $mime : 'application/octet-stream',
            'size' => max(0, (int) ($attachment['size'] ?? filesize($path) ?: 0)),
            'source_attachment_id' => max(0, (int) ($attachment['source_attachment_id'] ?? 0)),
        ];
    }

    private function normalizeStoredAttachmentReference(int $attachmentId, int $groupId): array
    {
        $service = new EmailAttachmentService($this->pdo);
        $attachment = $service->findById($attachmentId);
        if ($attachment === null) {
            return $this->error('Uno de los attachment_ids no existe en el dominio mail.', 404);
        }
        if ($groupId > 0 && max(0, (int) ($attachment['group_id'] ?? 0)) !== $groupId) {
            return $this->error('Uno de los attachment_ids no pertenece al tenant activo.', 403);
        }

        $size = max(0, (int) ($attachment['size_bytes'] ?? 0));
        if ($size <= 0 || $size > self::MAX_REPLY_ATTACHMENT_BYTES) {
            return $this->error('Uno de los attachment_ids supera el límite permitido de 15 MB.', 422);
        }
        if (!$this->isOutgoingAttachmentAllowed(
            (string) ($attachment['original_name'] ?? ''),
            (string) ($attachment['mime_type'] ?? '')
        )) {
            return $this->error('Uno de los attachment_ids está bloqueado por política de seguridad.', 422);
        }

        $resolved = $service->resolveRead($attachment);
        $path = trim((string) ($resolved['path'] ?? ''));
        if (($resolved['mode'] ?? '') !== 'path' || $path === '' || !is_file($path) || !is_readable($path)) {
            return $this->error('Uno de los attachment_ids no se puede leer desde almacenamiento.', 422);
        }

        return [
            'ok' => true,
            'attachment' => [
                'path' => $path,
                'name' => trim((string) ($attachment['original_name'] ?? '')) !== '' ? (string) $attachment['original_name'] : 'adjunto.bin',
                'mime' => trim((string) ($attachment['mime_type'] ?? '')) !== '' ? (string) $attachment['mime_type'] : 'application/octet-stream',
                'size' => $size,
                'source_attachment_id' => $attachmentId,
            ],
        ];
    }

    private function isOutgoingAttachmentAllowed(string $name, string $mime): bool
    {
        $extension = strtolower(trim((string) pathinfo($name, PATHINFO_EXTENSION)));
        if ($extension !== '' && isset(self::BLOCKED_ATTACHMENT_EXTENSIONS[$extension])) {
            return false;
        }

        $normalizedMime = strtolower(trim($mime));
        if ($normalizedMime !== '' && isset(self::BLOCKED_ATTACHMENT_MIME_TYPES[$normalizedMime])) {
            return false;
        }

        return true;
    }
}
