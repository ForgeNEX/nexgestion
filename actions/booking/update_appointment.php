<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/booking/update_appointment.php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Application/Service/BookingService.php';

$service = new \App\Application\Service\BookingService($pdo);
$result = array_key_exists('meeting_link', $_POST) || array_key_exists('meeting_channel', $_POST)
    ? $service->updateAppointmentCommunication((int) ($_POST['id'] ?? 0), $_POST)
    : $service->setAppointmentStatus((int) ($_POST['id'] ?? 0), (string) ($_POST['status'] ?? ''));

return [
    'ok' => (bool) ($result['ok'] ?? false),
    'error' => $result['ok'] ?? false ? null : (string) ($result['error'] ?? 'Error al actualizar la cita.'),
    'message' => $result['ok'] ?? false ? (string) ($result['message'] ?? 'Estado de reserva actualizado.') : null,
];
