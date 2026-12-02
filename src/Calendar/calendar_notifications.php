<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

require_once __DIR__ . '/../Mail/smtp_mailer.php';
require_once __DIR__ . '/../Mail/smtp_mailer.php';
require_once __DIR__ . '/../Mail/system_mail_template.php';
require_once dirname(__DIR__, 2) . '/helpers.php';

function calendar_notifications_absolute_url(PDO $pdo, string $url): string
{
    return app_absolute_url($url, $pdo);
}

function calendar_staff_recipients(PDO $pdo, array $userIds): array
{
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));
    if ($userIds === []) {
        return [];
    }
    $placeholders = implode(', ', array_fill(0, count($userIds), '?'));
    $stmt = $pdo->prepare("SELECT id, name, email FROM users WHERE id IN ($placeholders) AND status = 'active'");
    $stmt->execute($userIds);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $row) {
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        $out[] = [
            'name' => trim((string) ($row['name'] ?? 'Equipo')),
            'email' => $email,
        ];
    }
    return $out;
}

function calendar_notify_schedule_change(PDO $pdo, array $payload): void
{
    $title = trim((string) ($payload['title'] ?? 'Evento'));
    $action = trim((string) ($payload['action'] ?? 'actualizado'));
    $href = trim((string) ($payload['href'] ?? 'router.php?view=calendario'));
    $startAt = trim((string) ($payload['start_at'] ?? ''));
    $endAt = trim((string) ($payload['end_at'] ?? ''));
    $clientId = (int) ($payload['client_id'] ?? 0);
    $prospectId = (int) ($payload['prospect_id'] ?? 0);
    $ownerUserId = (int) ($payload['owner_user_id'] ?? 0);
    $eventId = (int) ($payload['event_id'] ?? 0);
    $guestEmail = strtolower(trim((string) ($payload['guest_email'] ?? '')));
    $guestName = trim((string) ($payload['guest_name'] ?? 'Invitado'));
    $notifyPolicy = strtolower(trim((string) ($payload['notify_policy'] ?? 'staff_and_clients')));
    $visibilityScope = strtolower(trim((string) ($payload['visibility_scope'] ?? 'shared')));
    if (!in_array($notifyPolicy, ['staff_only', 'clients_only', 'staff_and_clients', 'none'], true)) {
        $notifyPolicy = 'staff_and_clients';
    }
    if (!in_array($visibilityScope, ['shared', 'private'], true)) {
        $visibilityScope = 'shared';
    }

    $staffUserIds = [];
    if ($ownerUserId > 0) {
        $staffUserIds[] = $ownerUserId;
    }
    if ($clientId > 0 && $visibilityScope !== 'private') {
        try {
            $stmt = $pdo->prepare('SELECT user_id FROM client_staff_assignments WHERE client_id = :client_id');
            $stmt->execute([':client_id' => $clientId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $uid = (int) ($row['user_id'] ?? 0);
                if ($uid > 0) {
                    $staffUserIds[] = $uid;
                }
            }
        } catch (Throwable $e) {
        }
    }
    if ($eventId > 0) {
        try {
            $stmt = $pdo->prepare('SELECT user_id FROM core_calendar_event_participants WHERE event_id = :event_id');
            $stmt->execute([':event_id' => $eventId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $uid = (int) ($row['user_id'] ?? 0);
                if ($uid > 0) {
                    $staffUserIds[] = $uid;
                }
            }
        } catch (Throwable $e) {
        }
    }
    $staffUserIds = array_values(array_unique(array_filter($staffUserIds, static fn($v) => (int) $v > 0)));

    $when = $startAt;
    if ($endAt !== '' && $endAt !== $startAt) {
        $when .= ' - ' . $endAt;
    }
    $msg = sprintf('%s %s (%s)', $title, $action, $when);
    if (in_array($notifyPolicy, ['staff_only', 'staff_and_clients'], true)) {
        foreach ($staffUserIds as $uid) {
            core_notify((int) $uid, $msg, 'info', $href, [
                'source' => 'calendar:event_' . $action,
                // Este bloque ya genera una invitación/resumen de calendario.
                'skip_email' => true,
            ]);
        }
        $absoluteHref = calendar_notifications_absolute_url($pdo, $href);
        foreach (calendar_staff_recipients($pdo, $staffUserIds) as $recipient) {
            try {
                $staffHtml = system_mail_render($pdo, [
                    'eyebrow' => 'Calendario',
                    'title' => 'Evento ' . $action,
                    'lead' => 'Se ha actualizado un evento que afecta a tu agenda.',
                    'accent' => '#2563eb',
                    'accent_soft' => '#eff6ff',
                    'cta_label' => 'Abrir calendario',
                    'cta_url' => $absoluteHref,
                    'summary_rows' => [
                        ['label' => 'Evento', 'value' => $title],
                        ['label' => 'Acción', 'value' => $action],
                        ['label' => 'Horario', 'value' => $when],
                    ],
                    'footer_text' => 'Revisa tu agenda y confirma cualquier ajuste interno necesario.',
                ]);
                smtp_mailer_transactional_send(
                    $pdo,
                    (string) ($recipient['email'] ?? ''),
                    '[' . APP_NAME . '] Evento actualizado: ' . $title,
                    "Se ha actualizado un evento que te afecta.\n\nTítulo: {$title}\nAcción: {$action}\nHorario: {$when}\n\nAbrir: {$absoluteHref}",
                    $staffHtml,
                    (string) ($recipient['name'] ?? 'Equipo'),
                    [],
                    5
                );
            } catch (Throwable $e) {
            }
        }
    }

    $emails = [];
    if ($visibilityScope !== 'private' && $clientId > 0) {
        try {
            $stmt = $pdo->prepare('SELECT name, email FROM clients WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $clientId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($row) {
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $emails[$email] = trim((string) ($row['name'] ?? 'Cliente'));
                }
            }
        } catch (Throwable $e) {
        }
    } elseif ($visibilityScope !== 'private' && $prospectId > 0) {
        try {
            $stmt = $pdo->prepare('SELECT name, email FROM prospects WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $prospectId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($row) {
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $emails[$email] = trim((string) ($row['name'] ?? 'Lead'));
                }
            }
        } catch (Throwable $e) {
        }
    }
    if ($visibilityScope !== 'private' && filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) {
        $emails[$guestEmail] = $guestName !== '' ? $guestName : 'Invitado';
    }

    if (in_array($notifyPolicy, ['clients_only', 'staff_and_clients'], true)) {
        $absoluteHref = calendar_notifications_absolute_url($pdo, $href);
        foreach ($emails as $email => $name) {
            try {
                $clientHtml = system_mail_render($pdo, [
                    'eyebrow' => 'Calendario',
                    'title' => 'Cambio en tu cita',
                    'lead' => 'Tu evento o cita ha sido actualizado. Te compartimos el nuevo horario.',
                    'accent' => '#16a34a',
                    'accent_soft' => '#f0fdf4',
                    'summary_rows' => [
                        ['label' => 'Evento', 'value' => $title],
                        ['label' => 'Acción', 'value' => $action],
                        ['label' => 'Nuevo horario', 'value' => $when],
                    ],
                    'footer_text' => 'Si necesitas reprogramar o aclarar cualquier detalle, responde a este correo o contacta con el equipo.',
                ]);
                smtp_mailer_transactional_send(
                    $pdo,
                    (string) $email,
                    '[' . APP_NAME . '] Reprogramación: ' . $title,
                    "Tu cita/evento se ha {$action}.\n\nTítulo: {$title}\nNuevo horario: {$when}\n\nAcceso: {$absoluteHref}",
                    $clientHtml,
                    (string) $name,
                    [],
                    5
                );
            } catch (Throwable $e) {
            }
        }
    }
}
