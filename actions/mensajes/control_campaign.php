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

$campaignId = (int) ($_POST['campaign_id'] ?? 0);
$operation = strtolower(trim((string) ($_POST['operation'] ?? '')));

$result = mensajes_campaign_control($pdo, $campaignId, $operation);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo operar la campaña.')];
}

return [
    'ok' => true,
    'error' => null,
    'result_type' => (string) ($result['result_type'] ?? 'campaign_updated'),
    'campaign_id' => $campaignId,
    'status' => (string) ($result['status'] ?? ''),
];
