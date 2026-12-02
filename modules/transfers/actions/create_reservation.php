<?php

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../lib.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/src/Modulos/GestorModulos.php';

$guard = transfers_action_bootstrap($pdo);
if (!$guard['ok']) {
    return $guard;
}
try {
    transfers_create_reservation($pdo, [
        'customer_name' => $_POST['customer_name'] ?? '',
        'customer_email' => $_POST['customer_email'] ?? '',
        'customer_phone' => $_POST['customer_phone'] ?? '',
        'origin_location_id' => $_POST['origin_location_id'] ?? 0,
        'destination_location_id' => $_POST['destination_location_id'] ?? 0,
        'travel_date' => $_POST['travel_date'] ?? '',
        'travel_time' => $_POST['travel_time'] ?? '',
        'trip_type' => $_POST['trip_type'] ?? 'one-way',
        'return_date' => $_POST['return_date'] ?? '',
        'return_time' => $_POST['return_time'] ?? '',
        'origin_reference' => $_POST['origin_reference'] ?? '',
        'destination_reference' => $_POST['destination_reference'] ?? '',
        'return_origin_reference' => $_POST['return_origin_reference'] ?? '',
        'return_destination_reference' => $_POST['return_destination_reference'] ?? '',
        'passengers' => $_POST['passengers'] ?? 0,
        'vehicle_id' => $_POST['vehicle_id'] ?? 0,
        'notes' => $_POST['notes'] ?? '',
        'source_channel' => 'staff',
        'created_by_user_id' => $guard['user_id'],
    ]);
    transfers_action_redirect('admin.php?view=transfers_panel&notice=created');
} catch (Throwable $e) {
    if ($e instanceof InvalidArgumentException) {
        transfers_action_fail(422, $e->getMessage());
    }
    error_log('transfers create_reservation: ' . $e->getMessage());
    transfers_action_fail(500, 'No se pudo crear la reserva.');
}
