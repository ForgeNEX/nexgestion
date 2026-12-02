<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Jobs;

use App\Queue\JobDispatcher;
use App\Queue\JobHandler;
use PDO;

class MailCampaignJob implements JobHandler
{
    private const REQUEUE_DELAY_SECONDS = 60;

    public function handle(array $payload): void
    {
        global $pdo;
        if (!($pdo instanceof PDO)) {
            return;
        }

        require_once dirname(__DIR__) . '/Mail/campaign_mailer.php';
        require_once dirname(__DIR__) . '/Mail/campaign_preferences.php';

        $campaignId = (int) ($payload['campaign_id'] ?? 0);
        if ($campaignId <= 0) {
            return;
        }

        $stmtCampaign = $pdo->prepare('SELECT * FROM email_campaigns WHERE id = :id LIMIT 1');
        $stmtCampaign->execute([':id' => $campaignId]);
        $campaign = $stmtCampaign->fetch(PDO::FETCH_ASSOC);
        if (!$campaign) {
            return;
        }

        $campaignStatus = strtolower(trim((string) ($campaign['status'] ?? 'draft')));
        if ($campaignStatus === 'cancelled') {
            return;
        }
        if ($campaignStatus === 'paused') {
            return;
        }

        $subject = trim((string) ($campaign['subject'] ?? ''));
        $htmlBody = trim((string) ($campaign['content'] ?? ''));
        if ($subject === '' || $htmlBody === '') {
            $this->markCampaignFailed($pdo, $campaignId, 'Campaña sin asunto o contenido.');
            return;
        }

        $dripRate = (int) ($campaign['drip_rate'] ?? 1);
        if ($dripRate < 1) {
            $dripRate = 1;
        }
        if ($dripRate > 60) {
            $dripRate = 60;
        }

        $attachments = $this->buildAttachments((string) ($campaign['attachments'] ?? ''));
        $filters = $this->parseJson((string) ($campaign['filters'] ?? ''));
        $provider = strtolower(trim((string) ($filters['delivery_provider'] ?? 'default')));
        if (!in_array($provider, ['default', 'brevo'], true)) {
            $provider = 'default';
        }

        $stmtPending = $pdo->prepare('
            SELECT id, recipient_name, recipient_email, attempts
            FROM email_campaign_deliveries
            WHERE campaign_id = :campaign_id AND status = :status
            ORDER BY id ASC
            LIMIT :batch
        ');
        $stmtPending->bindValue(':campaign_id', $campaignId, PDO::PARAM_INT);
        $stmtPending->bindValue(':status', 'pending');
        $stmtPending->bindValue(':batch', $dripRate, PDO::PARAM_INT);
        $stmtPending->execute();
        $pendingRows = $stmtPending->fetchAll(PDO::FETCH_ASSOC);

        if (count($pendingRows) === 0) {
            $this->finalizeCampaignStatus($pdo, $campaignId);
            return;
        }

        foreach ($pendingRows as $row) {
            $deliveryId = (int) ($row['id'] ?? 0);
            $toEmail = trim((string) ($row['recipient_email'] ?? ''));
            $toName = trim((string) ($row['recipient_name'] ?? ''));
            $attempts = (int) ($row['attempts'] ?? 0);

            if ($deliveryId <= 0 || $toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
                $this->markDeliveryFailed($pdo, $deliveryId, $attempts, 'Destinatario inválido.');
                continue;
            }

            $textBody = $this->htmlToText($htmlBody);
            $preferencesUrl = campaign_preferences_url($pdo, $toEmail, 'manage');
            $unsubscribeUrl = campaign_preferences_unsubscribe_url($pdo, $toEmail);
            if (is_string($preferencesUrl) && $preferencesUrl !== '' && is_string($unsubscribeUrl) && $unsubscribeUrl !== '') {
                $prepared = campaign_preferences_append_footer($htmlBody, $textBody, $preferencesUrl, $unsubscribeUrl);
                $htmlBodyPrepared = (string) ($prepared['html'] ?? $htmlBody);
                $textBodyPrepared = (string) ($prepared['text'] ?? $textBody);
            } else {
                $htmlBodyPrepared = $htmlBody;
                $textBodyPrepared = $textBody;
            }

            $customHeaders = [
                'X-Mailin-custom' => 'campaign_id:' . $campaignId . '|delivery_id:' . $deliveryId . '|recipient:' . strtolower($toEmail),
            ];
            if (is_string($unsubscribeUrl) && $unsubscribeUrl !== '') {
                $customHeaders['List-Unsubscribe'] = '<' . $unsubscribeUrl . '>';
                $customHeaders['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';
            }
            $result = campaign_mailer_send(
                $pdo,
                $toEmail,
                $subject,
                $textBodyPrepared,
                $htmlBodyPrepared,
                $toName !== '' ? $toName : null,
                [
                    'attachments' => $attachments,
                    'provider' => $provider,
                    'headers' => $customHeaders,
                ]
            );

            if ((bool) ($result['ok'] ?? false)) {
                $this->markDeliverySent($pdo, $deliveryId, $attempts, $this->buildProviderTraceMeta($result));
                continue;
            }

            $error = trim((string) ($result['error'] ?? 'Error del proveedor de campañas desconocido.'));
            $this->markDeliveryFailed($pdo, $deliveryId, $attempts, $error, $this->buildProviderTraceMeta($result));
        }

        $stmtRemaining = $pdo->prepare('SELECT COUNT(*) FROM email_campaign_deliveries WHERE campaign_id = :campaign_id AND status = :status');
        $stmtRemaining->execute([
            ':campaign_id' => $campaignId,
            ':status' => 'pending',
        ]);
        $remaining = (int) $stmtRemaining->fetchColumn();

        if ($remaining > 0) {
            $dispatcher = new JobDispatcher($pdo);
            $dispatcher->dispatch(self::class, ['campaign_id' => $campaignId], self::REQUEUE_DELAY_SECONDS, 'default', 5);
            return;
        }

        $this->finalizeCampaignStatus($pdo, $campaignId);
    }

    private function buildAttachments(string $attachmentsJson): array
    {
        $decoded = [];
        if (trim($attachmentsJson) !== '') {
            try {
                $parsed = json_decode($attachmentsJson, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($parsed)) {
                    $decoded = $parsed;
                }
            } catch (\Throwable $e) {
                $decoded = [];
            }
        }

        $rootPath = dirname(__DIR__, 2);
        $attachments = [];
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }

            $relative = trim((string) ($item['path'] ?? ''));
            if ($relative === '') {
                continue;
            }

            $relative = ltrim(str_replace('\\', '/', $relative), '/');
            $absolute = $rootPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (!is_file($absolute) || !is_readable($absolute)) {
                continue;
            }

            $name = trim((string) ($item['name'] ?? basename($absolute)));
            if ($name === '') {
                $name = basename($absolute);
            }

            $attachments[] = [
                'path' => $absolute,
                'name' => $name,
                'mime' => 'application/octet-stream',
            ];
        }

        return $attachments;
    }

    private function htmlToText(string $html): string
    {
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;
        $text = trim($text);
        if ($text === '') {
            return 'Mensaje de campaña';
        }
        return $text;
    }

    private function parseJson(string $json): array
    {
        if (trim($json) === '') {
            return [];
        }
        try {
            $parsed = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            return is_array($parsed) ? $parsed : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function buildProviderTraceMeta(array $result): array
    {
        $provider = strtolower(trim((string) ($result['provider'] ?? '')));
        $providerMessageId = trim((string) ($result['provider_message_id'] ?? ($result['message_id'] ?? '')));
        $providerTraceSummary = trim((string) ($result['provider_trace_summary'] ?? ''));
        $providerResponseData = $result['provider_response_data'] ?? null;

        $providerResponseJson = null;
        if (is_array($providerResponseData)) {
            $encoded = json_encode($providerResponseData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($encoded) && $encoded !== '') {
                $providerResponseJson = $encoded;
            }
        } elseif (is_string($providerResponseData) && trim($providerResponseData) !== '') {
            $providerResponseJson = $providerResponseData;
        }

        return [
            'provider_key' => $provider !== '' ? $provider : null,
            'provider_message_id' => $providerMessageId !== '' ? $providerMessageId : null,
            'provider_trace_summary' => $providerTraceSummary !== '' ? $providerTraceSummary : null,
            'provider_response_json' => $providerResponseJson,
        ];
    }

    private function markDeliverySent(PDO $pdo, int $deliveryId, int $attempts, array $traceMeta = []): void
    {
        if ($deliveryId <= 0) {
            return;
        }
        $stmt = $pdo->prepare('
            UPDATE email_campaign_deliveries
            SET status = :status,
                attempts = :attempts,
                last_error = NULL,
                provider_key = :provider_key,
                provider_message_id = :provider_message_id,
                provider_trace_summary = :provider_trace_summary,
                provider_response_json = :provider_response_json,
                sent_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $stmt->execute([
            ':status' => 'sent',
            ':attempts' => $attempts + 1,
            ':provider_key' => $traceMeta['provider_key'] ?? null,
            ':provider_message_id' => $traceMeta['provider_message_id'] ?? null,
            ':provider_trace_summary' => $traceMeta['provider_trace_summary'] ?? null,
            ':provider_response_json' => $traceMeta['provider_response_json'] ?? null,
            ':id' => $deliveryId,
        ]);
    }

    private function markDeliveryFailed(PDO $pdo, int $deliveryId, int $attempts, string $error, array $traceMeta = []): void
    {
        if ($deliveryId <= 0) {
            return;
        }
        $stmt = $pdo->prepare('
            UPDATE email_campaign_deliveries
            SET status = :status,
                attempts = :attempts,
                last_error = :last_error,
                provider_key = :provider_key,
                provider_message_id = :provider_message_id,
                provider_trace_summary = :provider_trace_summary,
                provider_response_json = :provider_response_json,
                sent_at = NULL,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $stmt->execute([
            ':status' => 'failed',
            ':attempts' => $attempts + 1,
            ':last_error' => $error,
            ':provider_key' => $traceMeta['provider_key'] ?? null,
            ':provider_message_id' => $traceMeta['provider_message_id'] ?? null,
            ':provider_trace_summary' => $traceMeta['provider_trace_summary'] ?? null,
            ':provider_response_json' => $traceMeta['provider_response_json'] ?? null,
            ':id' => $deliveryId,
        ]);
    }

    private function finalizeCampaignStatus(PDO $pdo, int $campaignId): void
    {
        $stmtFailed = $pdo->prepare('SELECT COUNT(*) FROM email_campaign_deliveries WHERE campaign_id = :campaign_id AND status = :status');
        $stmtFailed->execute([
            ':campaign_id' => $campaignId,
            ':status' => 'failed',
        ]);
        $failedCount = (int) $stmtFailed->fetchColumn();

        $finalStatus = $failedCount > 0 ? 'failed' : 'sent';
        $stmtUpdate = $pdo->prepare('UPDATE email_campaigns SET status = :status WHERE id = :id');
        $stmtUpdate->execute([
            ':status' => $finalStatus,
            ':id' => $campaignId,
        ]);
    }

    private function markCampaignFailed(PDO $pdo, int $campaignId, string $error): void
    {
        $stmt = $pdo->prepare('UPDATE email_campaigns SET status = :status WHERE id = :id');
        $stmt->execute([
            ':status' => 'failed',
            ':id' => $campaignId,
        ]);
        error_log('Campaña #' . $campaignId . ' fallida: ' . $error);
    }
}
