<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/booking/delete_service.php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Application/Service/BookingService.php';

$service = new \App\Application\Service\BookingService($pdo);
$result = $service->deleteService((int) ($_POST['id'] ?? 0));

return [
    'ok' => (bool) ($result['ok'] ?? false),
    // El mensaje viaja hasta el aviso de la vista: sin el, una baja que
    // conserva citas pasadas se anunciaba igual que una limpia.
    'message' => (string) ($result['message'] ?? ''),
    'error' => $result['ok'] ?? false ? null : (string) ($result['error'] ?? 'Error al eliminar el servicio.'),
];
