<?php
/** Notificaciones transaccionales de asignación de rutas. */

function work_reports_notify_route_members(PDO $pdo, int $planId, array $memberIds, string $title, int $actorUserId = 0): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn (int $id): bool => $id > 0 && $id !== $actorUserId)));
    if ($planId <= 0 || $ids === []) {
        return;
    }

    $href = 'admin.php?view=work_reports_my_tasks&plan_id=' . $planId;
    $message = 'Tienes asignada la tarea de ruta: ' . ($title !== '' ? $title : 'Sin título');
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, name, email FROM users WHERE id IN ({$marks})");
    $stmt->execute($ids);
    $recipients = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    require_once dirname(__DIR__, 3) . '/helpers.php';
    require_once dirname(__DIR__, 3) . '/src/Mail/smtp_mailer.php';
    require_once dirname(__DIR__, 3) . '/src/Mail/smtp_mailer.php';
    require_once dirname(__DIR__, 3) . '/src/Mail/system_mail_template.php';

    foreach ($recipients as $recipient) {
        $userId = (int) ($recipient['id'] ?? 0);
        if ($userId <= 0) continue;
        core_notify($userId, $message, 'info', $href, [
            'source' => 'work_reports.route_assignment',
            'plan_id' => $planId,
        ]);

        $email = strtolower(trim((string) ($recipient['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || (function_exists('smtp_mailer_is_available') && !smtp_mailer_is_available($pdo))) {
            continue;
        }
        $absoluteHref = app_absolute_url($href, $pdo);
        $text = $message . "\n\nAbre tu parte: " . $absoluteHref;
        $html = system_mail_render($pdo, [
            'eyebrow' => 'Partes de trabajo',
            'title' => 'Nueva tarea asignada',
            'lead' => $message,
            'accent' => '#2563eb',
            'accent_soft' => '#eff6ff',
            'cta_label' => 'Abrir mis partes',
            'cta_url' => $absoluteHref,
            'footer_text' => 'Recibes este aviso porque formas parte del equipo asignado.',
        ]);
        smtp_mailer_transactional_send($pdo, $email, '[' . APP_NAME . '] Nueva tarea asignada', $text, $html, trim((string) ($recipient['name'] ?? '')) ?: null);
    }
}
