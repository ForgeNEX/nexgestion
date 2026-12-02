<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/prospectos/convert.php - Convertir prospecto a cliente

use App\Application\Service\ProspectService;

$id = (int) ($_POST['id'] ?? 0);
$service = new ProspectService($pdo);
$result = $service->convert($id, isset($current_user_id) ? (int) $current_user_id : 0);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo convertir el prospecto.')];
}
return [
    'ok' => true,
    'error' => null,
    'client_id' => (int) ($result['data']['client_id'] ?? 0),
];
