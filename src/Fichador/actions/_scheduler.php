<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

function fichador_scheduler_job_exists(PDO $pdo): bool
{
    $stmt = $pdo->prepare('SELECT id, payload FROM jobs WHERE queue = :queue AND reserved_at IS NULL AND failed_at IS NULL AND payload LIKE :job_class ORDER BY id DESC');
    $stmt->execute([':queue' => 'default', ':job_class' => '%FichadorAutoCloseJob%']);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($rows as $row) {
        $payload = json_decode((string) ($row['payload'] ?? ''), true);
        if (!is_array($payload)) {
            continue;
        }
        $class = (string) ($payload['class'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        if ($class === 'App\\Jobs\\FichadorAutoCloseJob' && ((string) ($data['mode'] ?? 'scheduler') === 'scheduler')) {
            return true;
        }
    }

    return false;
}

function fichador_enqueue_scheduler_job(PDO $pdo, int $delaySeconds = 10): bool
{
    if (fichador_scheduler_job_exists($pdo)) {
        return false;
    }
    if (!function_exists('app_queue')) {
        return false;
    }

    app_queue()->dispatch('App\\Jobs\\FichadorAutoCloseJob', ['mode' => 'scheduler'], max(0, $delaySeconds), 'default', 5);
    return true;
}
