<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

use App\Queue\JobDispatcher;
require_once dirname(__DIR__, 2) . '/src/Mail/campaign_suppression.php';
require_once dirname(__DIR__, 2) . '/src/Mail/campaign_mailer.php';

if (!function_exists('mensajes_mysql_enum_allows_value')) {
    function mensajes_mysql_enum_allows_value(PDO $pdo, string $table, string $column, string $expectedValue): bool
    {
        try {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver !== 'mysql') {
                return true;
            }
            $stmt = $pdo->prepare("
                SELECT COLUMN_TYPE
                FROM information_schema.columns
                WHERE table_schema = DATABASE()
                  AND table_name = :table_name
                  AND column_name = :column_name
                LIMIT 1
            ");
            $stmt->execute([
                ':table_name' => $table,
                ':column_name' => $column,
            ]);
            $columnType = strtolower(trim((string) ($stmt->fetchColumn() ?: '')));
            if ($columnType === '') {
                return true;
            }
            if (strpos($columnType, 'enum(') !== 0) {
                return true;
            }
            return strpos($columnType, "'" . strtolower($expectedValue) . "'") !== false;
        } catch (Throwable $e) {
            return true;
        }
    }
}

if (!function_exists('mensajes_parse_campaign_filters')) {
    function mensajes_parse_campaign_filters(?string $jsonFilters): array
    {
        if ($jsonFilters === null || trim($jsonFilters) === '') {
            return [];
        }

        try {
            $parsed = json_decode($jsonFilters, true, 512, JSON_THROW_ON_ERROR);
            return is_array($parsed) ? $parsed : [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('mensajes_build_recipients')) {
    function mensajes_clients_has_consent_support(PDO $pdo): bool
    {
        static $cache = null;
        if (is_bool($cache)) {
            return $cache;
        }
        try {
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $rows = $pdo->query("PRAGMA table_info(clients)")->fetchAll(PDO::FETCH_ASSOC);
                $cols = [];
                foreach ($rows as $row) {
                    $cols[] = strtolower(trim((string) ($row['name'] ?? '')));
                }
                $cache = in_array('marketing_consent_status', $cols, true);
                return $cache;
            }

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM information_schema.columns
                WHERE table_schema = DATABASE()
                  AND table_name = 'clients'
                  AND column_name = 'marketing_consent_status'
            ");
            $stmt->execute();
            $cache = ((int) $stmt->fetchColumn()) > 0;
            return $cache;
        } catch (Throwable $e) {
            $cache = false;
            return false;
        }
    }

    function mensajes_build_recipients(PDO $pdo, array $filters): array
    {
        $where = ["email IS NOT NULL", "TRIM(email) <> ''"];
        $params = [];
        $consentSupported = mensajes_clients_has_consent_support($pdo);
        $suppressionSupported = campaign_suppression_table_exists($pdo);

        if ($consentSupported) {
            $where[] = "LOWER(TRIM(COALESCE(marketing_consent_status, 'unknown'))) = 'granted'";
        }
        if ($suppressionSupported) {
            $where[] = "NOT EXISTS (
                SELECT 1
                FROM email_campaign_suppressions ecs
                WHERE ecs.is_active = 1
                  AND LOWER(TRIM(ecs.email)) = LOWER(TRIM(clients.email))
            )";
        }

        $province = trim((string) ($filters['province'] ?? ''));
        if ($province !== '') {
            $where[] = 'province = :province';
            $params[':province'] = $province;
        }

        $city = trim((string) ($filters['city'] ?? ''));
        if ($city !== '') {
            $where[] = 'city = :city';
            $params[':city'] = $city;
        }

        $stmt = $pdo->prepare(
            'SELECT name, email FROM clients WHERE ' . implode(' AND ', $where) . ' ORDER BY id ASC'
        );
        $stmt->execute($params);

        $recipients = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $recipients[$email] = [
                'email' => $email,
                'name' => $name,
            ];
        }

        return array_values($recipients);
    }
}

if (!function_exists('mensajes_dispatch_campaign')) {
    function mensajes_seed_campaign_deliveries(PDO $pdo, int $campaignId, array $recipients, bool $resetExisting = true): void
    {
        if ($campaignId <= 0) {
            return;
        }
        if ($resetExisting) {
            $stmtDeleteDeliveries = $pdo->prepare('DELETE FROM email_campaign_deliveries WHERE campaign_id = :campaign_id');
            $stmtDeleteDeliveries->execute([':campaign_id' => $campaignId]);
        }

        $stmtInsert = $pdo->prepare('
            INSERT INTO email_campaign_deliveries (campaign_id, recipient_name, recipient_email, status, attempts, created_at, updated_at)
            VALUES (:campaign_id, :recipient_name, :recipient_email, :status, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ');
        foreach ($recipients as $recipient) {
            $stmtInsert->execute([
                ':campaign_id' => $campaignId,
                ':recipient_name' => $recipient['name'],
                ':recipient_email' => $recipient['email'],
                ':status' => 'pending',
            ]);
        }
    }

    function mensajes_queue_campaign_job(PDO $pdo, array $campaign): array
    {
        $campaignId = (int) ($campaign['id'] ?? 0);
        $scheduledAtRaw = trim((string) ($campaign['scheduled_at'] ?? ''));
        $delaySeconds = 0;
        $nextStatus = 'processing';
        if ($scheduledAtRaw !== '') {
            $scheduledTs = strtotime($scheduledAtRaw);
            if ($scheduledTs !== false) {
                $delaySeconds = max(0, $scheduledTs - time());
                if ($delaySeconds > 0) {
                    $nextStatus = 'scheduled';
                }
            }
        }

        $dispatcher = new JobDispatcher($pdo);
        $dispatcher->dispatch(
            \App\Jobs\MailCampaignJob::class,
            ['campaign_id' => $campaignId],
            $delaySeconds,
            'default',
            5
        );

        $stmtUpdateCampaign = $pdo->prepare('UPDATE email_campaigns SET status = :status WHERE id = :id');
        $stmtUpdateCampaign->execute([
            ':status' => $nextStatus,
            ':id' => $campaignId,
        ]);

        return ['status' => $nextStatus, 'delay_seconds' => $delaySeconds];
    }

    function mensajes_dispatch_campaign(PDO $pdo, int $campaignId): array
    {
        if ($campaignId <= 0) {
            return ['ok' => false, 'error' => 'Campaña inválida.'];
        }

        $stmtCampaign = $pdo->prepare('SELECT * FROM email_campaigns WHERE id = :id LIMIT 1');
        $stmtCampaign->execute([':id' => $campaignId]);
        $campaign = $stmtCampaign->fetch(PDO::FETCH_ASSOC);
        if (!$campaign) {
            return ['ok' => false, 'error' => 'Campaña no encontrada.'];
        }

        $status = strtolower(trim((string) ($campaign['status'] ?? '')));
        if (in_array($status, ['processing', 'sent', 'cancelled'], true)) {
            return ['ok' => false, 'error' => 'La campaña ya está en proceso o completada.'];
        }

        $provider = strtolower(trim((string) ($campaign['delivery_provider'] ?? 'default')));
        $providerSettings = campaign_mailer_load_settings($pdo);
        $providerResolution = campaign_mailer_resolve_provider($providerSettings, $provider);
        if (!(bool) ($providerResolution['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($providerResolution['error'] ?? 'Configura tu proveedor de campañas antes de enviar.')];
        }

        $filters = mensajes_parse_campaign_filters((string) ($campaign['filters'] ?? ''));
        $recipients = mensajes_build_recipients($pdo, $filters);
        if (count($recipients) === 0) {
            return ['ok' => false, 'error' => 'No hay destinatarios válidos para esta campaña.'];
        }

        try {
            $pdo->beginTransaction();
            mensajes_seed_campaign_deliveries($pdo, $campaignId, $recipients, true);
            $queueResult = mensajes_queue_campaign_job($pdo, $campaign);

            $pdo->commit();

            return [
                'ok' => true,
                'error' => null,
                'campaign_id' => $campaignId,
                'queued_recipients' => count($recipients),
                'status' => (string) ($queueResult['status'] ?? 'processing'),
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Error al despachar campaña: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo despachar la campaña.'];
        }
    }
}

if (!function_exists('mensajes_campaign_control')) {
    function mensajes_campaign_control(PDO $pdo, int $campaignId, string $operation): array
    {
        if ($campaignId <= 0) {
            return ['ok' => false, 'error' => 'Campaña inválida.'];
        }
        $operation = strtolower(trim($operation));
        if (!in_array($operation, ['pause', 'resume', 'cancel'], true)) {
            return ['ok' => false, 'error' => 'Operación de campaña no válida.'];
        }

        $stmtCampaign = $pdo->prepare('SELECT * FROM email_campaigns WHERE id = :id LIMIT 1');
        $stmtCampaign->execute([':id' => $campaignId]);
        $campaign = $stmtCampaign->fetch(PDO::FETCH_ASSOC);
        if (!$campaign) {
            return ['ok' => false, 'error' => 'Campaña no encontrada.'];
        }

        $status = strtolower(trim((string) ($campaign['status'] ?? 'draft')));

        try {
            $pdo->beginTransaction();

            if ($operation === 'pause') {
                if (!in_array($status, ['scheduled', 'processing'], true)) {
                    throw new RuntimeException('Solo se pueden pausar campañas programadas o en envío.');
                }
                $stmt = $pdo->prepare('UPDATE email_campaigns SET status = :status WHERE id = :id');
                $stmt->execute([':status' => 'paused', ':id' => $campaignId]);
                $pdo->commit();
                return ['ok' => true, 'status' => 'paused', 'result_type' => 'campaign_paused', 'campaign_id' => $campaignId];
            }

            if ($operation === 'cancel') {
                if (in_array($status, ['sent', 'cancelled'], true)) {
                    throw new RuntimeException('La campaña ya está finalizada o cancelada.');
                }
                $campaignCancelledValue = mensajes_mysql_enum_allows_value($pdo, 'email_campaigns', 'status', 'cancelled') ? 'cancelled' : 'failed';
                $deliveryCancelledValue = mensajes_mysql_enum_allows_value($pdo, 'email_campaign_deliveries', 'status', 'cancelled') ? 'cancelled' : 'failed';
                $stmt = $pdo->prepare('UPDATE email_campaigns SET status = :status, scheduled_at = NULL WHERE id = :id');
                $stmt->execute([':status' => $campaignCancelledValue, ':id' => $campaignId]);
                $stmtDeliveries = $pdo->prepare("UPDATE email_campaign_deliveries SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE campaign_id = :campaign_id AND status = 'pending'");
                $stmtDeliveries->execute([
                    ':status' => $deliveryCancelledValue,
                    ':campaign_id' => $campaignId,
                ]);
                $pdo->commit();
                return ['ok' => true, 'status' => $campaignCancelledValue, 'result_type' => 'campaign_cancelled', 'campaign_id' => $campaignId];
            }

            if ($status !== 'paused') {
                throw new RuntimeException('Solo se pueden reanudar campañas pausadas.');
            }

            $stmtPending = $pdo->prepare("SELECT COUNT(*) FROM email_campaign_deliveries WHERE campaign_id = :campaign_id AND status = 'pending'");
            $stmtPending->execute([':campaign_id' => $campaignId]);
            $pendingCount = (int) $stmtPending->fetchColumn();

            if ($pendingCount <= 0) {
                $filters = mensajes_parse_campaign_filters((string) ($campaign['filters'] ?? ''));
                $recipients = mensajes_build_recipients($pdo, $filters);
                if ($recipients === []) {
                    throw new RuntimeException('No hay destinatarios válidos para reanudar la campaña.');
                }
                mensajes_seed_campaign_deliveries($pdo, $campaignId, $recipients, true);
            }

            $queueResult = mensajes_queue_campaign_job($pdo, $campaign);
            $pdo->commit();
            return [
                'ok' => true,
                'status' => (string) ($queueResult['status'] ?? 'processing'),
                'result_type' => 'campaign_resumed',
                'campaign_id' => $campaignId,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
