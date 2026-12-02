<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../src/Mail/smtp_mailer.php';
require_once __DIR__ . '/../../../src/Mail/system_mail_template.php';
require_once __DIR__ . '/../lib/settings.php';

if (!function_exists('gt_notify_send_mail_safe')) {
    function gt_notify_send_mail_safe(PDO $pdo, string $toEmail, string $subject, string $textBody, ?string $toName = null, array $presentation = []): void
    {
        try {
            $html = system_mail_render($pdo, [
                'eyebrow' => 'Taller',
                'title' => (string) ($presentation['title'] ?? $subject),
                'lead' => (string) ($presentation['lead'] ?? 'Hay una actualización sobre tu vehículo.'),
                'accent' => '#ea580c',
                'accent_soft' => '#fff7ed',
                'summary_rows' => is_array($presentation['summary_rows'] ?? null) ? $presentation['summary_rows'] : [],
                'sections' => [[
                    'title' => 'Detalle',
                    'content_html' => '<div style="white-space:pre-wrap;">' . system_mail_escape($textBody) . '</div>',
                ]],
                'cta_label' => (string) ($presentation['cta_label'] ?? ''),
                'cta_url' => (string) ($presentation['cta_url'] ?? ''),
                'footer_text' => 'Esta notificación se ha generado por una actualización de tu orden de taller.',
            ]);
            $sent = smtp_mailer_transactional_send($pdo, $toEmail, $subject, $textBody, $html, $toName);
            if (!($sent['ok'] ?? false)) {
                throw new RuntimeException((string) ($sent['error'] ?? 'No se pudo encolar el correo de taller.'));
            }
        } catch (Throwable $e) {
            error_log('No se pudo encolar notificación de taller: ' . $e->getMessage());
        }
    }
}

if (!function_exists('gt_notify_admin_recipients')) {
    function gt_notify_admin_recipients(PDO $pdo): array
    {
        try {
            $stmt = $pdo->query("
                SELECT u.id, u.name, u.email, COALESCE(g.name,'') AS group_name
                FROM users u
                LEFT JOIN groups g ON g.id = u.group_id
                WHERE u.email IS NOT NULL AND TRIM(u.email) <> ''
                  AND (u.status IS NULL OR LOWER(TRIM(u.status)) <> 'inactivo')
                ORDER BY u.id ASC
            ");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            $groupName = strtolower(trim((string) ($row['group_name'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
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
        return $out;
    }
}

if (!function_exists('gt_notify_for_order')) {
    function gt_notify_for_order(PDO $pdo, int $orderId, string $kind, array $meta = []): void
    {
        if ($orderId <= 0) {
            return;
        }

        try {
            $stmt = $pdo->prepare('SELECT o.id,o.status,o.public_code,c.id AS client_id,c.name AS client_name,c.email AS client_email,v.plate
                                   FROM mod_gt_work_orders o
                                   INNER JOIN clients c ON c.id=o.client_id
                                   INNER JOIN mod_gt_vehicles v ON v.id=o.vehicle_id
                                   WHERE o.id = ? LIMIT 1');
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!is_array($order)) {
                return;
            }
        } catch (Throwable $e) {
            return;
        }

        $clientName = trim((string) ($order['client_name'] ?? 'Cliente'));
        $clientEmail = trim((string) ($order['client_email'] ?? ''));
        $plate = trim((string) ($order['plate'] ?? ''));
        $publicCode = trim((string) ($order['public_code'] ?? ''));
        $status = trim((string) ($order['status'] ?? ''));

        $adminHref = 'router.php?view=gt_orden&id=' . (int) $orderId;
        $publicTrackUrl = app_public_url('gestion-taller-seguimiento', ['code' => $publicCode]);
        $publicEstimateUrl = app_public_url('gestion-taller-presupuesto', ['code' => $publicCode]);
        $settings = gt_settings_get($pdo);
        $subjectPrefix = trim((string) ($settings['notifications']['subject_prefix'] ?? ('[' . APP_NAME . ']')));
        $statusLabel = gt_status_label($settings, $status);

        $vars = [
            'subject_prefix' => $subjectPrefix,
            'orden_id' => (string) $orderId,
            'placa' => $plate,
            'estado' => $statusLabel,
            'codigo' => $publicCode,
            'importe' => trim((string) ($meta['amount'] ?? '')),
            'pieza' => trim((string) ($meta['part_name'] ?? '')),
            'tracking_url' => $publicTrackUrl,
            'estimate_url' => $publicEstimateUrl,
            'portal_url' => app_path('portal.php'),
        ];
        $clientSubject = $subjectPrefix . ' Actualización taller · ' . ($plate !== '' ? $plate : ('Orden #' . $orderId));
        $clientBody = gt_template_render((string) ($settings['notifications']['client_status_changed'] ?? ''), $vars);
        $staffMsg = gt_template_render((string) ($settings['notifications']['staff_status_changed'] ?? ''), $vars);
        $staffType = 'info';

        if ($kind === 'order_created') {
            $staffMsg = gt_template_render((string) ($settings['notifications']['staff_order_created'] ?? ''), $vars);
            $staffType = 'warning';
            $clientSubject = gt_template_render((string) ($settings['notifications']['subject_order_created'] ?? '{subject_prefix} Recepción de vehículo registrada'), $vars);
            $clientBody = gt_template_render((string) ($settings['notifications']['client_order_created'] ?? ''), $vars);
        } elseif ($kind === 'status_changed') {
            $label = trim((string) ($meta['status_label'] ?? $statusLabel));
            $vars['estado'] = $label;
            $staffMsg = gt_template_render((string) ($settings['notifications']['staff_status_changed'] ?? ''), $vars);
            $clientSubject = gt_template_render((string) ($settings['notifications']['subject_status_changed'] ?? '{subject_prefix} Estado de reparación actualizado'), $vars);
            $clientBody = gt_template_render((string) ($settings['notifications']['client_status_changed'] ?? ''), $vars);
        } elseif ($kind === 'estimate_sent') {
            $amount = trim((string) ($meta['amount'] ?? ''));
            $vars['importe'] = $amount;
            $staffMsg = gt_template_render((string) ($settings['notifications']['staff_estimate_sent'] ?? ''), $vars);
            $staffType = 'success';
            $clientSubject = gt_template_render((string) ($settings['notifications']['subject_estimate_sent'] ?? '{subject_prefix} Presupuesto disponible para aprobación'), $vars);
            $clientBody = gt_template_render((string) ($settings['notifications']['client_estimate_sent'] ?? ''), $vars);
        } elseif ($kind === 'part_received') {
            $vars['estado'] = trim((string) ($meta['status_label'] ?? 'Pieza recibida'));
            $staffMsg = gt_template_render((string) ($settings['notifications']['staff_part_received'] ?? 'Pieza recibida en taller · #{orden_id} · {placa} · {pieza}'), $vars);
            $staffType = 'warning';
            $clientSubject = gt_template_render((string) ($settings['notifications']['subject_part_received'] ?? '{subject_prefix} Pieza recibida para tu reparación'), $vars);
            $clientBody = gt_template_render((string) ($settings['notifications']['client_part_received'] ?? ''), $vars);
        } elseif ($kind === 'vehicle_ready') {
            $vars['estado'] = trim((string) ($meta['status_label'] ?? 'Listo para entrega'));
            $staffMsg = gt_template_render((string) ($settings['notifications']['staff_vehicle_ready'] ?? 'Vehículo listo para entrega · #{orden_id} · {placa}'), $vars);
            $staffType = 'success';
            $clientSubject = gt_template_render((string) ($settings['notifications']['subject_vehicle_ready'] ?? '{subject_prefix} Vehículo listo para entrega'), $vars);
            $clientBody = gt_template_render((string) ($settings['notifications']['client_vehicle_ready'] ?? ''), $vars);
        }

        foreach (gt_notify_admin_recipients($pdo) as $admin) {
            $adminId = (int) ($admin['id'] ?? 0);
            if ($adminId > 0) {
                core_notify($adminId, $staffMsg, $staffType, $adminHref);
            }
        }

        if (filter_var($clientEmail, FILTER_VALIDATE_EMAIL)) {
            $isEstimate = $kind === 'estimate_sent';
            gt_notify_send_mail_safe($pdo, $clientEmail, $clientSubject, $clientBody, $clientName !== '' ? $clientName : null, [
                'title' => $clientSubject,
                'lead' => 'Hay una actualización en la orden de tu vehículo.',
                'summary_rows' => [
                    ['label' => 'Orden', 'value' => '#' . $orderId],
                    ['label' => 'Vehículo', 'value' => $plate !== '' ? $plate : 'No indicado'],
                    ['label' => 'Estado', 'value' => $statusLabel !== '' ? $statusLabel : 'Actualizado'],
                ],
                'cta_label' => $isEstimate ? 'Ver presupuesto' : 'Ver seguimiento',
                'cta_url' => $isEstimate ? $publicEstimateUrl : $publicTrackUrl,
            ]);
        }
    }
}
