<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_dispatch_utils.php';

try {
    $provinces = $pdo->query("SELECT DISTINCT province FROM clients WHERE province IS NOT NULL AND TRIM(province) <> '' ORDER BY province ASC")->fetchAll(PDO::FETCH_COLUMN);
    $cities = $pdo->query("SELECT DISTINCT city FROM clients WHERE city IS NOT NULL AND TRIM(city) <> '' ORDER BY city ASC")->fetchAll(PDO::FETCH_COLUMN);

    $audienceTotal = count(mensajes_build_recipients($pdo, []));
    $queuePending = (int) $pdo->query("SELECT COUNT(*) FROM email_campaigns WHERE status IN ('draft','scheduled')")->fetchColumn();
    $campaignsTotal = (int) $pdo->query("SELECT COUNT(*) FROM email_campaigns")->fetchColumn();
} catch (PDOException $e) {
    $provinces = [];
    $cities = [];
    $audienceTotal = 0;
    $queuePending = 0;
    $campaignsTotal = 0;
}

return [
    'provinces' => array_filter($provinces),
    'cities' => array_filter($cities),
    'audience_total' => $audienceTotal,
    'queue_pending' => $queuePending,
    'campaigns_total' => $campaignsTotal,
];
