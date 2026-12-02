<?php

declare(strict_types=1);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE modules (slug TEXT); INSERT INTO modules (slug) VALUES ('transfers');");
$pdo->exec("CREATE TABLE public_route_aliases (module_slug TEXT, endpoint_id TEXT, title TEXT, target_file TEXT, methods TEXT, alias_path TEXT, is_enabled INTEGER, is_iframe_enabled INTEGER, iframe_height INTEGER, created_at TEXT, updated_at TEXT)");
$pdo->exec("CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT); CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT);");
$sql = (string) file_get_contents(__DIR__ . '/../db/install.sqlite.sql');
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    $pdo->exec($statement);
}
require_once __DIR__ . '/../lib.php';

$guardSource = (string) file_get_contents(__DIR__ . '/../actions/_guard.php');
if (!str_contains($guardSource, 'auth_get_current_user($pdo)')) {
    throw new RuntimeException('Transfers action guard must pass PDO to the auth contract.');
}

$travelDate = date('Y-m-d', strtotime('+1 day'));
$quote = transfers_quote($pdo, 1, 3, $travelDate, '10:00', 2);
if (count($quote['vehicles']) !== 3) {
    throw new RuntimeException('Expected three available vehicle options.');
}
$reservation = transfers_create_reservation($pdo, [
    'customer_name' => 'Auditoría MVP',
    'customer_email' => 'audit@example.test',
    'customer_phone' => '600000000',
    'origin_location_id' => 1,
    'destination_location_id' => 3,
    'travel_date' => $travelDate,
    'travel_time' => '10:00',
    'destination_reference' => 'Hotel auditoría',
    'passengers' => 2,
    'vehicle_id' => (int) $quote['vehicles'][0]['id'],
]);
$roundTripDate = date('Y-m-d', strtotime('+3 day'));
$roundTripReturnDate = date('Y-m-d', strtotime('+4 day'));
$roundTripQuote = transfers_quote($pdo, 1, 3, $roundTripDate, '10:00', 2, 'round-trip', $roundTripReturnDate, '18:00');
if (count($roundTripQuote['vehicles']) !== 3 || (float) $roundTripQuote['vehicles'][0]['price'] !== 156.0) {
    throw new RuntimeException('Expected round-trip price and availability.');
}
$roundTrip = transfers_create_reservation($pdo, [
    'customer_name' => 'Auditoría ida y vuelta',
    'customer_email' => 'roundtrip@example.test',
    'customer_phone' => '611000000',
    'origin_location_id' => 1,
    'destination_location_id' => 3,
    'travel_date' => $roundTripDate,
    'travel_time' => '10:00',
    'trip_type' => 'round-trip',
    'return_date' => $roundTripReturnDate,
    'return_time' => '18:00',
    'destination_reference' => 'Hotel demo',
    'return_origin_reference' => 'Recepción hotel demo',
    'passengers' => 2,
    'vehicle_id' => (int) $roundTripQuote['vehicles'][0]['id'],
]);
$events = transfers_calendar_events($pdo, date('Y-m-d'), date('Y-m-d', strtotime('+5 day')));
if ((int) $reservation['id'] !== 1 || (int) $roundTrip['id'] !== 2 || count($events) !== 3) {
    throw new RuntimeException('Reservation was not projected to the calendar.');
}
$pdo->exec("CREATE TABLE payment_orders (id INTEGER PRIMARY KEY, status TEXT, provider_code TEXT, payment_method TEXT, paid_at TEXT)");
$pdo->exec("INSERT INTO payment_orders (id, status, provider_code, payment_method, paid_at) VALUES (77, 'paid', 'stripe', 'card', CURRENT_TIMESTAMP)");
$pdo->exec("UPDATE mod_transfers_reservations SET payment_order_id = 77, payment_status = 'pending' WHERE id = 1");
$paidReservation = transfers_reservation($pdo, 1);
if (($paidReservation['payment_status'] ?? '') !== 'paid' || ($paidReservation['status'] ?? '') !== 'confirmed') {
    throw new RuntimeException('Payment status was not synchronized from Payments Core.');
}

echo "Transfers MVP flow OK\n";
