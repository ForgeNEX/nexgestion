<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/Mail/MailboxSchema.php';
require_once __DIR__ . '/../../src/Mail/MailMonitoringService.php';
require_once __DIR__ . '/../../src/Application/Service/OutboundEmailService.php';

if (!function_exists('mail_thread_reply_collect_upload_attachments')) {
    function mail_thread_reply_collect_upload_attachments(array $filesPayload): array
    {
        $names = is_array($filesPayload['name'] ?? null) ? $filesPayload['name'] : [];
        $tmpNames = is_array($filesPayload['tmp_name'] ?? null) ? $filesPayload['tmp_name'] : [];
        $errors = is_array($filesPayload['error'] ?? null) ? $filesPayload['error'] : [];
        $sizes = is_array($filesPayload['size'] ?? null) ? $filesPayload['size'] : [];

        $totalFiles = count($names);
        if ($totalFiles > 5) {
            return ['ok' => false, 'error' => 'Solo se permiten hasta 5 adjuntos por respuesta.'];
        }

        $blockedExt = [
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
        ];

        $attachments = [];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        for ($index = 0; $index < $totalFiles; $index++) {
            $originalName = trim((string) ($names[$index] ?? ''));
            if ($originalName === '') {
                continue;
            }

            $errorCode = (int) ($errors[$index] ?? UPLOAD_ERR_NO_FILE);
            if ($errorCode === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($errorCode !== UPLOAD_ERR_OK) {
                return ['ok' => false, 'error' => 'Uno de los adjuntos no se pudo subir correctamente.'];
            }

            $tmpFile = trim((string) ($tmpNames[$index] ?? ''));
            $fileSize = max(0, (int) ($sizes[$index] ?? 0));
            if ($tmpFile === '' || !is_uploaded_file($tmpFile)) {
                return ['ok' => false, 'error' => 'Se detectó un adjunto inválido.'];
            }
            if ($fileSize <= 0 || $fileSize > 15728640) {
                return ['ok' => false, 'error' => 'Cada adjunto debe pesar entre 1 byte y 15 MB.'];
            }

            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if ($extension !== '' && isset($blockedExt[$extension])) {
                return ['ok' => false, 'error' => 'Uno de los adjuntos usa una extensión bloqueada por seguridad.'];
            }

            $mimeType = strtolower(trim((string) $finfo->file($tmpFile)));
            if ($mimeType === '') {
                $mimeType = 'application/octet-stream';
            }

            $attachments[] = [
                'tmp_path' => $tmpFile,
                'path' => $tmpFile,
                'name' => $originalName,
                'mime' => $mimeType,
                'size' => $fileSize,
            ];
        }

        return ['ok' => true, 'attachments' => $attachments];
    }
}

$mailThreadId = max(0, (int) ($_POST['thread_id'] ?? 0));
$replyBody = trim((string) ($_POST['reply_body'] ?? ''));
$replySubject = trim((string) ($_POST['reply_subject'] ?? ''));
$mailThreadReplyResult = null;
$mailThreadReplyBody = $replyBody;
$mailThreadDetail = null;
$mailThreadMessages = [];

try {
    $mailMonitoringService = new \App\Mail\MailMonitoringService($pdo);
    $mailThreadDetail = $mailMonitoringService->getThreadDetail($mailThreadId);
    $mailThreadMessages = $mailMonitoringService->getThreadMessages($mailThreadId, 120);

    if ($mailThreadDetail === null) {
        http_response_code(404);
        echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">El hilo de correo no existe.</div>';
        return;
    }

    if ($replyBody === '') {
        $mailThreadReplyResult = ['ok' => false, 'error' => 'Debes escribir el cuerpo de la respuesta antes de enviarla.'];
        include __DIR__ . '/../../views/partials/mail_thread_slideover.php';
        return;
    }

    $attachmentsResult = mail_thread_reply_collect_upload_attachments($_FILES['reply_attachments'] ?? []);
    if (!($attachmentsResult['ok'] ?? false)) {
        $mailThreadReplyResult = ['ok' => false, 'error' => (string) ($attachmentsResult['error'] ?? 'No se pudieron preparar los adjuntos de la respuesta.')];
        include __DIR__ . '/../../views/partials/mail_thread_slideover.php';
        return;
    }

    $latestMessage = null;
    $latestInboundMessage = null;
    $references = [];
    foreach ($mailThreadMessages as $message) {
        if (!is_array($message)) {
            continue;
        }
        $latestMessage = $message;
        $messageId = trim((string) ($message['message_id'] ?? ''));
        if ($messageId !== '') {
            $references[] = $messageId;
        }
        if ((string) ($message['direction'] ?? '') === 'inbound') {
            $latestInboundMessage = $message;
        }
    }

    $toEmail = strtolower(trim((string) ($latestInboundMessage['from_email'] ?? '')));
    if ($toEmail === '') {
        $mailThreadReplyResult = ['ok' => false, 'error' => 'No se ha encontrado un remitente inbound válido para responder este hilo.'];
        include __DIR__ . '/../../views/partials/mail_thread_slideover.php';
        return;
    }

    $subject = trim((string) ($mailThreadDetail['subject'] ?? ''));
    if ($replySubject !== '') {
        $subject = $replySubject;
    }
    if ($subject === '') {
        $subject = 'Re: conversación';
    } elseif (!preg_match('/^\s*re\s*:/i', $subject)) {
        $subject = 'Re: ' . $subject;
    }

    $replyPayload = [
        'thread_id' => $mailThreadId,
        'to_email' => $toEmail,
        'to_name' => trim((string) ($latestInboundMessage['from_name'] ?? '')),
        'subject' => $subject,
        'text_body' => $replyBody,
        'html_body' => nl2br(htmlspecialchars($replyBody, ENT_QUOTES, 'UTF-8')),
        'source' => 'manual',
        'log_as_interaction' => false,
        'in_reply_to' => trim((string) ($latestMessage['message_id'] ?? '')),
        'references' => array_values(array_unique(array_filter(array_map(static fn($value): string => trim((string) $value), $references)))),
        'approval_required' => $_POST['approval_required'] ?? null,
        'approval_mode' => trim((string) ($_POST['approval_mode'] ?? '')),
        'approved_by_user_id' => max(0, (int) ($_POST['approved_by_user_id'] ?? ($current_user_id ?? 0))),
        'approved_at' => trim((string) ($_POST['approved_at'] ?? '')),
        'draft_generated_by' => trim((string) ($_POST['draft_generated_by'] ?? '')),
        'draft_provider' => trim((string) ($_POST['draft_provider'] ?? '')),
        'draft_model' => trim((string) ($_POST['draft_model'] ?? '')),
        'draft_summary_short' => trim((string) ($_POST['draft_summary_short'] ?? '')),
        'draft_rationale' => trim((string) ($_POST['draft_rationale'] ?? '')),
        'draft_review_note' => trim((string) ($_POST['draft_review_note'] ?? '')),
        'draft_risk_flags' => array_values(array_filter(array_map(static fn($value): string => trim((string) $value), is_array($_POST['draft_risk_flags'] ?? null) ? $_POST['draft_risk_flags'] : []))),
        'attachments' => is_array($attachmentsResult['attachments'] ?? null) ? $attachmentsResult['attachments'] : [],
    ];

    $primaryEntityType = strtolower(trim((string) ($mailThreadDetail['primary_entity_type'] ?? '')));
    $primaryEntityId = max(0, (int) ($mailThreadDetail['primary_entity_id'] ?? 0));
    if ($primaryEntityId > 0) {
        if ($primaryEntityType === 'client') {
            $replyPayload['client_id'] = $primaryEntityId;
        } elseif ($primaryEntityType === 'prospect') {
            $replyPayload['prospect_id'] = $primaryEntityId;
        } elseif (in_array($primaryEntityType, ['proposal', 'budget'], true)) {
            $replyPayload['commercial_document_type'] = $primaryEntityType;
            $replyPayload['commercial_document_id'] = $primaryEntityId;
        }
    }

    $sendResult = (new \App\Application\Service\OutboundEmailService($pdo))->send($replyPayload, (int) ($current_user_id ?? 0));
    $mailThreadReplyResult = [
        'ok' => (bool) ($sendResult['ok'] ?? false),
        'error' => $sendResult['ok'] ?? false ? null : (string) ($sendResult['message'] ?? $sendResult['error'] ?? 'No se pudo enviar la respuesta.'),
        'message' => $sendResult['ok'] ?? false ? 'Respuesta enviada y registrada en el hilo.' : null,
    ];

    $mailThreadDetail = $mailMonitoringService->getThreadDetail($mailThreadId);
    $mailThreadMessages = $mailMonitoringService->getThreadMessages($mailThreadId, 120);
} catch (\Throwable $e) {
    $mailThreadReplyResult = ['ok' => false, 'error' => 'No se pudo procesar la respuesta del hilo.'];
}

if ($mailThreadDetail !== null) {
    require __DIR__ . '/thread_slideover_context.php';
}
include __DIR__ . '/../../views/partials/mail_thread_slideover.php';
