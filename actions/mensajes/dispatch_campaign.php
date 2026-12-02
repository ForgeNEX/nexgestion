<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/mensajes/dispatch_campaign.php - Despachar campaña existente

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_dispatch_utils.php';

$campaignId = (int) ($_POST['campaign_id'] ?? 0);
if ($campaignId <= 0) {
    return ['ok' => false, 'error' => 'Debes indicar una campaña válida.'];
}

$dispatch = mensajes_dispatch_campaign($pdo, $campaignId);
if (!$dispatch['ok']) {
    return $dispatch;
}

return [
    'ok' => true,
    'error' => null,
    'result_type' => 'campaign_dispatched',
    'campaign_id' => $campaignId,
    'audience_estimate' => (int) ($dispatch['queued_recipients'] ?? 0),
    'status' => (string) ($dispatch['status'] ?? 'processing'),
    'attachments_count' => 0,
];
