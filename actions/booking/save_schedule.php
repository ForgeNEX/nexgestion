<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/booking/save_schedule.php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Application/Service/BookingService.php';

$service = new \App\Application\Service\BookingService($pdo);
$result = $service->saveSchedule((int) ($_POST['id'] ?? 0), $_POST);

return [
    'ok' => (bool) ($result['ok'] ?? false),
    'error' => $result['ok'] ?? false ? null : (string) ($result['error'] ?? 'Error al guardar el horario.'),
];
