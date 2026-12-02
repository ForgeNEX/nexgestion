<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/src/Database/SchemaMetadataCache.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/src/Agent/AgentScopeResolver.php';
require_once dirname(__DIR__) . '/src/Agent/AgentOperationProtocolRegistry.php';
require_once dirname(__DIR__) . '/src/Agent/AgentActionService.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "agent_booking_list_contract_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, value TEXT)');
$pdo->exec('CREATE TABLE mod_booking_services (
    id INTEGER PRIMARY KEY, name TEXT, description TEXT, duration_minutes INTEGER,
    price REAL, is_active INTEGER, sort_order INTEGER, schedule_id INTEGER,
    meeting_channel TEXT, meeting_link TEXT, created_at TEXT
)');
$pdo->exec('CREATE TABLE mod_booking_appointments (id INTEGER PRIMARY KEY)');
$pdo->exec('CREATE TABLE booking_services (
    id INTEGER PRIMARY KEY, legacy_service_id INTEGER, profile_code TEXT, name TEXT,
    description TEXT, duration_minutes INTEGER, price REAL, is_active INTEGER,
    sort_order INTEGER, meeting_channel TEXT, meeting_link TEXT, created_at TEXT,
    updated_at TEXT
)');
$pdo->exec('CREATE TABLE booking_reservations (
    id INTEGER PRIMARY KEY, legacy_appointment_id INTEGER, profile_code TEXT,
    service_id INTEGER, client_id INTEGER, prospect_id INTEGER, guest_name TEXT, guest_email TEXT,
    guest_phone TEXT, meeting_channel TEXT, meeting_link TEXT, reminder_windows TEXT,
    reminder_targets TEXT, party_size INTEGER, starts_at TEXT, ends_at TEXT,
    status TEXT, notes TEXT, created_at TEXT, updated_at TEXT, calendar_event_id INTEGER
)');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, email TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)');

$service = new App\Agent\AgentActionService($pdo, ['scopes' => ['booking:read']]);
$result = $service->execute('list_booking_appointments', []);
$data = (array) ($result['data'] ?? []);
$payload = (array) ($data['payload'] ?? []);
$searchResult = $service->execute('list_booking_appointments', ['q' => 'sin-coincidencias']);
$bookingSource = (string) file_get_contents(dirname(__DIR__) . '/src/Application/Service/BookingService.php');

$assertions = [
    ($result['ok'] ?? false) === true,
    (int) ($result['status'] ?? 0) === 200,
    array_key_exists('entity_id', $data) && $data['entity_id'] === null,
    ($data['canonical_url'] ?? '') === '/api/v1/booking/appointments',
    ($payload['items'] ?? null) === [],
    (int) ($payload['total'] ?? -1) === 0,
    ($searchResult['ok'] ?? false) === true,
    str_contains($bookingSource, 'a.guest_name LIKE :q_guest_name'),
    str_contains($bookingSource, 'a.guest_email LIKE :q_guest_email'),
    str_contains($bookingSource, 'a.guest_phone LIKE :q_guest_phone'),
    str_contains($bookingSource, 's.name LIKE :q_service_name'),
];

if (in_array(false, $assertions, true)) {
    fwrite(STDERR, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(1);
}

echo "agent_booking_list_contract_test: OK\n";
