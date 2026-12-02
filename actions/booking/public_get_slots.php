<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/booking/public_get_slots.php
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../src/Application/Service/BookingService.php';

header('Content-Type: application/json');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['error' => 'Metodo HTTP no permitido.']);
    exit;
}

$rateIp = app_client_ip();
$rateKey = 'booking_slots|' . ($rateIp !== '' ? $rateIp : 'unknown');
if (!app_rate_limit_allow($rateKey, 90, 60)) {
    http_response_code(429);
    echo json_encode(['error' => 'Demasiadas solicitudes. Espera un minuto e inténtalo de nuevo.']);
    exit;
}

$date = $_GET['date'] ?? '';
$serviceId = (int) ($_GET['service_id'] ?? 0);
$partySize = max(1, (int) ($_GET['party_size'] ?? 1));
$preferredGroupId = max(0, (int) ($_GET['group_id'] ?? 0));

if ($serviceId <= 0) {
    $fallbackStmt = $pdo->query('SELECT id FROM booking_services WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 1');
    $serviceId = (int) ($fallbackStmt ? $fallbackStmt->fetchColumn() : 0);
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $serviceId <= 0) {
    echo json_encode(['error' => 'Datos inválidos']);
    exit;
}

try {
    $service = new \App\Application\Service\BookingService($pdo);
    $result = $service->availableSlots($date, $serviceId, $partySize, $preferredGroupId);
    if (!($result['ok'] ?? false)) {
        http_response_code((int) ($result['status'] ?? 422));
        echo json_encode(['error' => (string) ($result['error'] ?? 'Error interno')]);
        exit;
    }

    echo json_encode([
        'slots' => $result['data']['slots'] ?? [],
        'party_size' => $partySize,
        'group_id' => $preferredGroupId,
    ]);
} catch (Throwable $e) {
    error_log('Error get_slots booking: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo json_encode(['error' => 'Error interno']);
}
