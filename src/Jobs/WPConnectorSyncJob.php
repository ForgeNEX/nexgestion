<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Jobs;

use App\Queue\JobHandler;
use PDO;

class WPConnectorSyncJob implements JobHandler
{
    private const DEFAULT_PULL_INTERVAL_MINUTES = 10;
    private const RESCHEDULE_DELAY_SECONDS = 300;

    public function handle(array $payload): void
    {
        global $pdo;
        if (!($pdo instanceof PDO)) {
            return;
        }

        require_once dirname(__DIR__, 2) . '/modules/wp_connector/lib/sync.php';
        wp_connector_ensure_schema($pdo);

        $isEnabled = $this->moduleEnabled($pdo);
        if (!$isEnabled) {
            return;
        }

        $mode = (string) ($payload['mode'] ?? 'scheduler');
        if ($mode !== 'scheduler') {
            return;
        }

        $intervalMinutes = max(1, (int) ($payload['interval_minutes'] ?? self::DEFAULT_PULL_INTERVAL_MINUTES));
        $sites = $this->loadActiveSites($pdo);

        foreach ($sites as $site) {
            $siteId = (int) ($site['id'] ?? 0);
            if ($siteId <= 0) {
                continue;
            }

            try {
                $siteMode = strtolower(trim((string) ($site['mode'] ?? 'pull')));
                if (in_array($siteMode, ['pull', 'hybrid'], true) && $this->isDueForPull($site, $intervalMinutes)) {
                    $stats = wp_connector_pull_site($pdo, $site);
                    wp_connector_insert_run($pdo, $siteId, 'success', 'all', $stats, null);
                }
            } catch (\Throwable $e) {
                wp_connector_insert_run($pdo, $siteId, 'failed', 'all', null, $e->getMessage());
            }
        }

        try {
            wp_connector_process_pending_webhooks($pdo, null, 200);
        } catch (\Throwable $e) {
            // Evitar romper la auto-programación por errores de webhook.
        }

        wp_connector_enqueue_scheduler_job($pdo, self::RESCHEDULE_DELAY_SECONDS);
    }

    private function moduleEnabled(PDO $pdo): bool
    {
        $stmt = $pdo->prepare('SELECT enabled, installed FROM modules WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => 'wp_connector']);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) {
            return false;
        }
        return ((int) ($row['enabled'] ?? 0) === 1) && ((int) ($row['installed'] ?? 0) === 1);
    }

    private function loadActiveSites(PDO $pdo): array
    {
        $stmt = $pdo->query('SELECT * FROM wp_connector_sites WHERE is_active = 1 ORDER BY id ASC');
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    private function isDueForPull(array $site, int $intervalMinutes): bool
    {
        $lastPullAt = trim((string) ($site['last_pull_at'] ?? ''));
        if ($lastPullAt === '') {
            return true;
        }
        $lastTs = strtotime($lastPullAt);
        if ($lastTs === false) {
            return true;
        }
        return (time() - $lastTs) >= ($intervalMinutes * 60);
    }
}
