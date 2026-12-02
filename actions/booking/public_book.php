<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/booking/public_book.php
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../src/Application/Service/BookingService.php';
require_once __DIR__ . '/../../src/Booking/BookingProfileManager.php';

header('Content-Type: application/json');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'POST'));
if ($method !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'error' => 'Metodo HTTP no permitido.']);
    exit;
}

app_require_same_origin_for_public_write('json');

$rateIp = app_client_ip();
$rateKey = 'booking_public_book|' . ($rateIp !== '' ? $rateIp : 'unknown');
if (!app_rate_limit_allow($rateKey, 20, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Demasiadas solicitudes. Espera un minuto e inténtalo de nuevo.']);
    exit;
}

$jsonInput = file_get_contents('php://input');
$data = json_decode($jsonInput, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    die(json_encode(['success' => false, 'error' => 'JSON inválido']));
}

$serviceId = (int) ($data['service_id'] ?? 0);
$date = trim((string) ($data['date'] ?? ''));
$time = trim((string) ($data['time'] ?? ''));
$name = trim((string) ($data['name'] ?? ''));
$email = trim((string) ($data['email'] ?? ''));
$phone = trim((string) ($data['phone'] ?? ''));
$notes = trim((string) ($data['notes'] ?? ''));
$partySize = max(1, (int) ($data['party_size'] ?? 1));
$preferredGroupId = max(0, (int) ($data['preferred_group_id'] ?? $data['group_id'] ?? 0));

$profileManager = new \App\Booking\BookingProfileManager($pdo);
$profilePayload = $profileManager->getProfilePayload();
$capabilities = $profileManager->getCapabilitiesPayload();
$activeCapabilities = (array) ($capabilities['active_capabilities'] ?? []);

if ($serviceId <= 0) {
    $fallbackStmt = $pdo->query('SELECT id FROM booking_services WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 1');
    $serviceId = (int) ($fallbackStmt ? $fallbackStmt->fetchColumn() : 0);
}

if ($serviceId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time) || $name === '' || $email === '') {
    die(json_encode(['success' => false, 'error' => 'Faltan campos obligatorios o el formato es incorrecto.']));
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die(json_encode(['success' => false, 'error' => 'Email inválido.']));
}

if (!empty($activeCapabilities['party_size']) && $partySize <= 0) {
    die(json_encode(['success' => false, 'error' => 'Debes indicar el número de comensales.']));
}

try {
    $service = new \App\Application\Service\BookingService($pdo);
    $result = $service->createAppointment([
        'service_id' => $serviceId,
        'date' => $date,
        'time' => $time,
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'notes' => $notes,
        'party_size' => $partySize,
        'preferred_group_id' => $preferredGroupId,
        'profile_code' => (string) ($profilePayload['profile'] ?? 'generic'),
        'status' => 'confirmed',
    ], true);

    if (!($result['ok'] ?? false)) {
        http_response_code((int) ($result['status'] ?? 422));
        echo json_encode(['success' => false, 'error' => (string) ($result['error'] ?? 'Error interno al procesar la reserva.')]);
        exit;
    }

    echo json_encode(['success' => true, 'appointment_id' => (int) ($result['data']['id'] ?? 0)]);
} catch (Throwable $e) {
    error_log('Error public_book: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno al procesar la reserva.']);
}
