<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

declare(strict_types=1);

require_once __DIR__ . '/../Mail/smtp_mailer.php';
require_once __DIR__ . '/../Mail/system_mail_template.php';
require_once dirname(__DIR__, 2) . '/helpers.php';

function tickets_email_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function tickets_notification_base_url(PDO $pdo): ?string
{
    return app_public_base_url($pdo);
}

function tickets_notification_admin_url(PDO $pdo, int $ticketId): string
{
    return app_absolute_url('admin.php?view=tickets_view&id=' . $ticketId, $pdo);
}

function tickets_notification_ticket_snapshot(PDO $pdo, int $ticketId): array
{
    if ($ticketId <= 0) {
        return [];
    }

    try {
        $stmt = $pdo->prepare("
            SELECT
                t.id,
                t.subject,
                t.status,
                t.priority,
                t.department,
                t.source,
                t.client_id,
                t.guest_name,
                t.guest_email,
                t.guest_phone,
                t.created_at,
                t.created_by_user_id,
                c.name AS client_name,
                c.email AS client_email,
                c.phone AS client_phone
            FROM mod_tickets t
            LEFT JOIN clients c ON c.id = t.client_id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable) {
        $row = [];
    }

    if ($row === []) {
        return [];
    }

    try {
        $messageStmt = $pdo->prepare("
            SELECT message, is_staff_reply, created_at
            FROM mod_ticket_messages
            WHERE ticket_id = :ticket_id
            ORDER BY id DESC
            LIMIT 1
        ");
        $messageStmt->execute([':ticket_id' => $ticketId]);
        $messageRow = $messageStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable) {
        $messageRow = [];
    }

    $contactName = trim((string) ($row['client_name'] ?? ''));
    if ($contactName === '') {
        $contactName = trim((string) ($row['guest_name'] ?? ''));
    }
    $contactEmail = trim((string) ($row['client_email'] ?? ''));
    if ($contactEmail === '') {
        $contactEmail = trim((string) ($row['guest_email'] ?? ''));
    }
    $contactPhone = trim((string) ($row['client_phone'] ?? ''));
    if ($contactPhone === '') {
        $contactPhone = trim((string) ($row['guest_phone'] ?? ''));
    }

    return [
        'ticket_id' => $ticketId,
        'client_id' => (int) ($row['client_id'] ?? 0),
        'owner_user_id' => (int) ($row['created_by_user_id'] ?? 0),
        'subject' => trim((string) ($row['subject'] ?? '')),
        'status' => trim((string) ($row['status'] ?? '')),
        'priority' => trim((string) ($row['priority'] ?? '')),
        'department' => trim((string) ($row['department'] ?? '')),
        'source' => trim((string) ($row['source'] ?? '')),
        'contact_name' => $contactName,
        'contact_email' => $contactEmail,
        'contact_phone' => $contactPhone,
        'latest_message' => trim((string) ($messageRow['message'] ?? '')),
        'latest_message_at' => trim((string) ($messageRow['created_at'] ?? '')),
        'latest_message_is_staff_reply' => (int) ($messageRow['is_staff_reply'] ?? 0) === 1,
    ];
}

function tickets_notification_ticket_meta(PDO $pdo, int $ticketId): array
{
    if ($ticketId <= 0) {
        return [
            'priority' => '',
            'priority_label' => 'Sin prioridad',
            'department' => '',
            'department_label' => 'Sin departamento',
            'owner_name' => '',
            'owner_label' => 'Sin asignar',
        ];
    }

    try {
        $stmt = $pdo->prepare("
            SELECT t.priority, t.department, t.created_by_user_id, u.name AS owner_name
            FROM mod_tickets t
            LEFT JOIN users u ON u.id = t.created_by_user_id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $row = [];
    }

    $priority = strtolower(trim((string) ($row['priority'] ?? '')));
    $department = trim((string) ($row['department'] ?? ''));
    $ownerName = trim((string) ($row['owner_name'] ?? ''));
    $ownerId = (int) ($row['created_by_user_id'] ?? 0);

    $priorityLabel = match ($priority) {
        'low', 'baja' => 'Baja',
        'high', 'alta' => 'Alta',
        'urgent', 'urgente' => 'Urgente',
        'normal', 'media', '' => 'Normal',
        default => ucfirst($priority),
    };

    return [
        'priority' => $priority,
        'priority_label' => $priorityLabel,
        'department' => $department,
        'department_label' => $department !== '' ? $department : 'Sin departamento',
        'owner_name' => $ownerName,
        'owner_label' => $ownerName !== '' ? $ownerName : ($ownerId > 0 ? ('Usuario #' . $ownerId) : 'Sin asignar'),
    ];
}

function tickets_build_staff_email_body(
    PDO $pdo,
    string $eventLabel,
    int $ticketId,
    string $subject,
    string $clientName,
    string $clientEmail
): string {
    $snapshot = tickets_notification_ticket_snapshot($pdo, $ticketId);
    $subject = trim($subject) !== '' ? trim($subject) : ((string) ($snapshot['subject'] ?? 'Sin asunto'));
    $clientName = trim($clientName) !== '' ? trim($clientName) : ((string) ($snapshot['contact_name'] ?? 'Cliente no identificado'));
    $clientEmail = trim($clientEmail) !== '' ? trim($clientEmail) : ((string) ($snapshot['contact_email'] ?? 'Sin email'));
    $clientPhone = trim((string) ($snapshot['contact_phone'] ?? ''));
    $latestMessage = trim((string) ($snapshot['latest_message'] ?? ''));
    $targetUrl = tickets_notification_admin_url($pdo, $ticketId);
    $meta = tickets_notification_ticket_meta($pdo, $ticketId);

    $lines = [
        $eventLabel,
        '',
        'Datos del ticket',
        '-------------',
        'ID: #' . $ticketId,
        'Asunto: ' . $subject,
        'Cliente: ' . $clientName,
        'Email: ' . $clientEmail,
        'Movil: ' . ($clientPhone !== '' ? $clientPhone : 'Sin teléfono'),
        'Prioridad: ' . (string) ($meta['priority_label'] ?? 'Normal'),
        'Departamento: ' . (string) ($meta['department_label'] ?? 'Sin departamento'),
        'Responsable: ' . (string) ($meta['owner_label'] ?? 'Sin asignar'),
    ];
    if ($latestMessage !== '') {
        $lines[] = '';
        $lines[] = 'Mensaje';
        $lines[] = '-------';
        $lines[] = $latestMessage;
    }
    $lines[] = '';
    $lines[] = 'Abrir ticket:';
    $lines[] = $targetUrl;
    return implode("\n", $lines);
}

function tickets_build_staff_email_html(
    PDO $pdo,
    string $eventLabel,
    int $ticketId,
    string $subject,
    string $clientName,
    string $clientEmail,
    string $accentHex = '#f97316',
    string $accentSoftHex = '#fff7ed'
): string {
    $snapshot = tickets_notification_ticket_snapshot($pdo, $ticketId);
    $subject = trim($subject) !== '' ? trim($subject) : ((string) ($snapshot['subject'] ?? 'Sin asunto'));
    $clientName = trim($clientName) !== '' ? trim($clientName) : ((string) ($snapshot['contact_name'] ?? 'Cliente no identificado'));
    $clientEmail = trim($clientEmail) !== '' ? trim($clientEmail) : ((string) ($snapshot['contact_email'] ?? 'Sin email'));
    $clientPhone = trim((string) ($snapshot['contact_phone'] ?? ''));
    $latestMessage = trim((string) ($snapshot['latest_message'] ?? ''));
    $targetUrl = tickets_notification_admin_url($pdo, $ticketId);
    $meta = tickets_notification_ticket_meta($pdo, $ticketId);
    $messageHtml = $latestMessage !== ''
        ? '<div style="white-space:pre-wrap;">' . tickets_email_escape($latestMessage) . '</div>'
        : '<div>Sin mensaje disponible.</div>';

    return system_mail_render($pdo, [
        'eyebrow' => 'Tickets CRM',
        'title' => $eventLabel,
        'lead' => 'Se ha detectado actividad en soporte. Puedes revisar el contexto completo desde el CRM o actuar directamente con la información de este correo.',
        'accent' => $accentHex,
        'accent_soft' => $accentSoftHex,
        'cta_label' => 'Abrir ticket en el CRM',
        'cta_url' => $targetUrl,
        'summary_rows' => [
            ['label' => 'Ticket', 'value' => '#' . $ticketId],
            ['label' => 'Asunto', 'value' => $subject],
            ['label' => 'Cliente / lead', 'value' => $clientName],
            ['label' => 'Correo', 'value' => $clientEmail],
            ['label' => 'Móvil', 'value' => $clientPhone !== '' ? $clientPhone : 'Sin teléfono'],
            ['label' => 'Prioridad', 'value' => (string) ($meta['priority_label'] ?? 'Normal')],
            ['label' => 'Departamento', 'value' => (string) ($meta['department_label'] ?? 'Sin departamento')],
            ['label' => 'Responsable', 'value' => (string) ($meta['owner_label'] ?? 'Sin asignar')],
        ],
        'sections' => [[
            'title' => 'Mensaje completo',
            'content_html' => $messageHtml,
        ]],
        'footer_text' => 'Revisa el historial y responde o reasigna el ticket si procede.',
    ]);
}

function tickets_outbound_email_enabled(): bool
{
    $flag = '';
    if (function_exists('app_env')) {
        $flag = trim((string) app_env('CRM_DISABLE_OUTBOUND_EMAIL', '0'));
    }
    if ($flag === '') {
        $flag = trim((string) getenv('CRM_DISABLE_OUTBOUND_EMAIL'));
    }

    return !in_array(strtolower($flag), ['1', 'true', 'yes', 'on'], true);
}

function tickets_admin_recipients(PDO $pdo): array
{
    try {
        $stmt = $pdo->query("
            SELECT u.id, u.name, u.email, COALESCE(g.name, '') AS group_name
            FROM users u
            LEFT JOIN groups g ON g.id = u.group_id
            WHERE u.email IS NOT NULL AND TRIM(u.email) <> ''
              AND LOWER(TRIM(COALESCE(u.status, ''))) NOT IN ('inactive', 'inactivo')
            ORDER BY u.id ASC
        ");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        return [];
    }

    $validRows = [];
    foreach ($rows as $row) {
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        $validRows[] = [
            'id' => (int) ($row['id'] ?? 0),
            'name' => trim((string) ($row['name'] ?? 'Staff')),
            'email' => $email,
            'group_name' => strtolower(trim((string) ($row['group_name'] ?? ''))),
        ];
    }

    $out = [];
    foreach ($validRows as $row) {
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        $groupName = strtolower(trim((string) ($row['group_name'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        if (!in_array($groupName, ['administrador', 'admin', 'administrator'], true)) {
            continue;
        }
        $out[] = [
            'id' => (int) ($row['id'] ?? 0),
            'name' => trim((string) ($row['name'] ?? 'Administrador')),
            'email' => $email,
        ];
    }
    // Fallback: si no hay grupos "admin" explícitos, notificar a todo staff activo con email.
    if ($out === []) {
        foreach ($validRows as $row) {
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? 'Staff'),
                'email' => (string) ($row['email'] ?? ''),
            ];
        }
    }
    return $out;
}

function tickets_notification_staff_recipients(PDO $pdo, int $ticketId): array
{
    $recipients = [];
    foreach (tickets_admin_recipients($pdo) as $recipient) {
        $userId = (int) ($recipient['id'] ?? 0);
        if ($userId > 0) {
            $recipients[$userId] = $recipient;
        }
    }

    $snapshot = tickets_notification_ticket_snapshot($pdo, $ticketId);
    $candidateIds = [(int) ($snapshot['owner_user_id'] ?? 0)];
    $clientId = (int) ($snapshot['client_id'] ?? 0);
    if ($clientId > 0 && function_exists('core_notif_client_staff_user_ids')) {
        $candidateIds = array_merge($candidateIds, core_notif_client_staff_user_ids($pdo, $clientId));
    }

    $lookup = $pdo->prepare("\n        SELECT id, name, email\n        FROM users\n        WHERE id = :id\n          AND email IS NOT NULL AND TRIM(email) <> ''\n          AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('inactive', 'inactivo')\n        LIMIT 1\n    ");
    foreach (array_unique(array_filter($candidateIds, static fn ($id): bool => (int) $id > 0)) as $candidateId) {
        try {
            $lookup->execute([':id' => (int) $candidateId]);
            $recipient = $lookup->fetch(PDO::FETCH_ASSOC) ?: [];
            $email = strtolower(trim((string) ($recipient['email'] ?? '')));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $recipients[(int) $recipient['id']] = [
                'id' => (int) $recipient['id'],
                'name' => trim((string) ($recipient['name'] ?? 'Staff')),
                'email' => $email,
            ];
        } catch (Throwable) {
            continue;
        }
    }

    return array_values($recipients);
}

function tickets_notification_email_context(PDO $pdo, int $ticketId): array
{
    $snapshot = tickets_notification_ticket_snapshot($pdo, $ticketId);
    $priority = trim((string) ($snapshot['priority'] ?? ''));
    $priorityLabels = [
        'low' => 'Baja',
        'normal' => 'Normal',
        'high' => 'Alta',
        'urgent' => 'Urgente',
    ];

    return [
        'email_summary_rows' => [
            ['label' => 'Ticket', 'value' => '#' . $ticketId],
            ['label' => 'Contacto', 'value' => trim((string) ($snapshot['contact_name'] ?? ''))],
            ['label' => 'Correo', 'value' => trim((string) ($snapshot['contact_email'] ?? ''))],
            ['label' => 'Canal', 'value' => trim((string) ($snapshot['source'] ?? ''))],
            ['label' => 'Departamento', 'value' => trim((string) ($snapshot['department'] ?? ''))],
            ['label' => 'Prioridad', 'value' => $priorityLabels[strtolower($priority)] ?? $priority],
        ],
        'email_detail_label' => 'Último mensaje del cliente',
        'email_detail' => trim((string) ($snapshot['latest_message'] ?? '')),
    ];
}

function tickets_log_mail_event(string $level, string $message, array $context = []): void
{
    try {
        if (function_exists('app_log')) {
            app_log()->log($level, $message, $context);
            return;
        }
    } catch (Throwable) {
        // fallback a error_log
    }

    $encoded = $context !== [] ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
    error_log('[tickets_mail][' . strtoupper($level) . '] ' . $message . ($encoded ? ' ' . $encoded : ''));
}

function tickets_send_mail_safe(PDO $pdo, string $toEmail, string $subject, string $textBody, ?string $toName = null, ?string $htmlBody = null): void
{
    if (!tickets_outbound_email_enabled()) {
        tickets_log_mail_event('warning', 'Ticket email descartado: outbound email desactivado.', [
            'to_email' => $toEmail,
            'subject' => $subject,
        ]);
        return;
    }
    if (function_exists('smtp_mailer_is_available') && !smtp_mailer_is_available($pdo)) {
        $smtpSettings = function_exists('smtp_mailer_load_settings') ? smtp_mailer_load_settings($pdo) : [];
        tickets_log_mail_event('warning', 'Ticket email descartado: SMTP no disponible o incompleto.', [
            'to_email' => $toEmail,
            'subject' => $subject,
            'smtp_mode' => (string) ($smtpSettings['mode'] ?? ''),
            'smtp_enabled' => (bool) ($smtpSettings['enabled'] ?? false),
            'smtp_host' => (string) ($smtpSettings['host'] ?? ''),
            'smtp_from_email' => (string) ($smtpSettings['from_email'] ?? ''),
            'platform_available' => (bool) ($smtpSettings['platform_available'] ?? false),
        ]);
        return;
    }
    try {
        $result = smtp_mailer_transactional_send($pdo, $toEmail, $subject, $textBody, $htmlBody, $toName);
        if (($result['ok'] ?? false) !== true) {
            tickets_log_mail_event('warning', 'Ticket email no enviado.', [
                'to_email' => $toEmail,
                'subject' => $subject,
                'result' => $result,
            ]);
            return;
        }

        tickets_log_mail_event('info', 'Ticket email aceptado por SMTP.', [
            'to_email' => $toEmail,
            'subject' => $subject,
            'message_id' => (string) ($result['message_id'] ?? ''),
        ]);
    } catch (Throwable $e) {
        tickets_log_mail_event('error', 'Ticket email lanzó excepción al encolarse.', [
            'to_email' => $toEmail,
            'subject' => $subject,
            'error' => $e->getMessage(),
        ]);
    }
}

function tickets_notify_new_from_client(
    PDO $pdo,
    int $ticketId,
    string $subject,
    string $clientName,
    string $clientEmail
): void {
    $href = 'router.php?view=tickets_view&id=' . $ticketId;
    $msg = 'Nuevo ticket #' . $ticketId . ': ' . $subject;
    $recipients = tickets_notification_staff_recipients($pdo, $ticketId);
    $emailContext = tickets_notification_email_context($pdo, $ticketId);

    tickets_log_mail_event('info', 'Iniciando notificaciones de nuevo ticket.', [
        'ticket_id' => $ticketId,
        'subject' => $subject,
        'client_email' => $clientEmail,
        'staff_recipients' => count($recipients),
    ]);

    if ($recipients === []) {
        tickets_log_mail_event('warning', 'Nuevo ticket sin destinatarios internos.', [
            'ticket_id' => $ticketId,
            'subject' => $subject,
            'client_email' => $clientEmail,
        ]);
    }

    foreach ($recipients as $recipient) {
        $recipientEmail = (string) ($recipient['email'] ?? '');
        try {
            $recipientId = (int) ($recipient['id'] ?? 0);
            if ($recipientId > 0) {
                core_notify($recipientId, $msg, 'warning', $href, array_merge([
                    'source' => 'tickets:new_from_client',
                    'entity_type' => 'ticket',
                    'entity_id' => $ticketId,
                    'delivery' => 'urgent',
                ], $emailContext));
            }
        } catch (Throwable $e) {
            tickets_log_mail_event('error', 'No se pudo notificar a un integrante por nuevo ticket.', [
                'ticket_id' => $ticketId,
                'to_email' => $recipientEmail,
                'error' => $e->getMessage(),
            ]);
        }
    }

    if (filter_var($clientEmail, FILTER_VALIDATE_EMAIL)) {
        try {
            $snapshot = tickets_notification_ticket_snapshot($pdo, $ticketId);
            $clientHtml = system_mail_render($pdo, [
                'eyebrow' => 'Soporte',
                'title' => 'Hemos recibido tu ticket',
                'lead' => 'Tu solicitud ya está registrada en nuestro sistema. Nuestro equipo la revisará lo antes posible.',
                'accent' => '#16a34a',
                'accent_soft' => '#f0fdf4',
                'summary_rows' => [
                    ['label' => 'Ticket', 'value' => '#' . $ticketId],
                    ['label' => 'Asunto', 'value' => trim($subject) !== '' ? trim($subject) : 'Sin asunto'],
                    ['label' => 'Correo de contacto', 'value' => $clientEmail],
                    ['label' => 'Teléfono', 'value' => trim((string) ($snapshot['contact_phone'] ?? '')) !== '' ? (string) ($snapshot['contact_phone'] ?? '') : 'No informado'],
                ],
                'sections' => [[
                    'title' => 'Mensaje recibido',
                    'content_html' => '<div style="white-space:pre-wrap;">' . tickets_email_escape((string) ($snapshot['latest_message'] ?? '')) . '</div>',
                ]],
                'footer_text' => 'Conserva este correo como referencia de tu solicitud.',
            ]);
            tickets_send_mail_safe(
                $pdo,
                $clientEmail,
                '[' . APP_NAME . '] Ticket recibido #' . $ticketId,
                "Hemos recibido tu ticket.\n\nTicket: #{$ticketId}\nAsunto: {$subject}\n\nTe responderemos lo antes posible.",
                $clientName,
                $clientHtml
            );
        } catch (Throwable $e) {
            tickets_log_mail_event('error', 'No se pudo enviar el acuse de nuevo ticket al cliente.', [
                'ticket_id' => $ticketId,
                'to_email' => $clientEmail,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

function tickets_notify_client_reply(
    PDO $pdo,
    int $ticketId,
    string $subject,
    string $clientName,
    string $clientEmail
): void {
    $href = 'router.php?view=tickets_view&id=' . $ticketId;
    $msg = 'Cliente respondió ticket #' . $ticketId;
    $recipients = tickets_notification_staff_recipients($pdo, $ticketId);
    $emailContext = tickets_notification_email_context($pdo, $ticketId);

    foreach ($recipients as $recipient) {
        $recipientId = (int) ($recipient['id'] ?? 0);
        if ($recipientId > 0) {
            core_notify($recipientId, $msg, 'info', $href, array_merge([
                'source' => 'tickets:client_reply',
                'entity_type' => 'ticket',
                'entity_id' => $ticketId,
                'delivery' => 'urgent',
            ], $emailContext));
        }
    }
}

function tickets_notify_staff_reply(
    PDO $pdo,
    int $ticketId,
    string $subject,
    string $clientName,
    string $clientEmail
): void {
    $msg = 'Staff respondió ticket #' . $ticketId;
    $href = 'router.php?view=tickets_view&id=' . $ticketId;
    foreach (tickets_notification_staff_recipients($pdo, $ticketId) as $recipient) {
        $recipientId = (int) ($recipient['id'] ?? 0);
        if ($recipientId > 0) {
            core_notify($recipientId, $msg, 'success', $href, [
                'source' => 'tickets:staff_reply',
                'entity_type' => 'ticket',
                'entity_id' => $ticketId,
            ]);
        }
    }

    if (filter_var($clientEmail, FILTER_VALIDATE_EMAIL)) {
        $snapshot = tickets_notification_ticket_snapshot($pdo, $ticketId);
        $clientHtml = system_mail_render($pdo, [
            'eyebrow' => 'Soporte',
            'title' => 'Tienes una nueva respuesta',
            'lead' => 'Nuestro equipo ha añadido una actualización a tu ticket.',
            'accent' => '#2563eb',
            'accent_soft' => '#eff6ff',
            'summary_rows' => [
                ['label' => 'Ticket', 'value' => '#' . $ticketId],
                ['label' => 'Asunto', 'value' => trim($subject) !== '' ? trim($subject) : 'Sin asunto'],
            ],
            'sections' => [[
                'title' => 'Resumen',
                'content_html' => '<div style="white-space:pre-wrap;">Tu solicitud sigue en seguimiento. Si necesitas ampliar información, responde por el canal habitual.</div>',
            ]],
            'footer_text' => 'Gracias por confiar en nuestro equipo de soporte.',
        ]);
        tickets_send_mail_safe(
            $pdo,
            $clientEmail,
            '[' . APP_NAME . '] Respuesta a tu ticket #' . $ticketId,
            "Tienes una nueva respuesta de soporte.\n\nTicket: #{$ticketId}\nAsunto: {$subject}\n\nAccede al portal para continuar el seguimiento.",
            $clientName,
            $clientHtml
        );
    }
}
