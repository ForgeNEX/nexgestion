<?php
declare(strict_types=1);

$root = dirname(__DIR__);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "booking_delete_appointment_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

require_once $root . '/config.php';
require_once $root . '/helpers.php';
require_once $root . '/src/Booking/BookingReservationProjector.php';
require_once $root . '/src/Application/Service/BookingService.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');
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
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)');
$pdo->exec('CREATE TABLE core_calendar_events (
    id INTEGER PRIMARY KEY, event_type TEXT, context TEXT, context_id INTEGER
)');
$pdo->exec('CREATE TABLE booking_reservations (
    id INTEGER PRIMARY KEY,
    legacy_appointment_id INTEGER,
    profile_code TEXT, service_id INTEGER, client_id INTEGER, prospect_id INTEGER,
    guest_name TEXT, guest_email TEXT, guest_phone TEXT,
    meeting_channel TEXT, meeting_link TEXT, reminder_windows TEXT, reminder_targets TEXT,
    party_size INTEGER, starts_at TEXT, ends_at TEXT, status TEXT, notes TEXT,
    created_at TEXT, updated_at TEXT, calendar_event_id INTEGER
)');
$pdo->exec('CREATE TABLE booking_reservation_meta (
    id INTEGER PRIMARY KEY,
    reservation_id INTEGER NOT NULL,
    meta_key TEXT,
    meta_value TEXT,
    FOREIGN KEY (reservation_id) REFERENCES booking_reservations(id) ON DELETE CASCADE
)');

// Simula una fila fantasma producida por un borrado legacy interrumpido.
$pdo->exec("INSERT INTO core_calendar_events (id, event_type, context, context_id) VALUES (91, 'booking', 'module', 501)");
$pdo->exec("INSERT INTO booking_reservations (
    id, legacy_appointment_id, profile_code, guest_name, guest_email, party_size,
    starts_at, ends_at, status, created_at, updated_at, calendar_event_id
) VALUES (
    51, 501, 'generic', 'Reserva huérfana', 'huerfana@example.test', 1,
    '2030-01-01 09:00:00', '2030-01-01 09:30:00', 'cancelled',
    '2030-01-01 08:00:00', '2030-01-01 08:00:00', 91
)");
$pdo->exec("INSERT INTO booking_reservation_meta (id, reservation_id, meta_key, meta_value) VALUES (1, 51, 'legacy_booking_appointment_id', '501')");

$service = new App\Application\Service\BookingService($pdo);
$result = $service->deleteAppointment(0, 51);

$assert(($result['ok'] ?? false) === true, 'Una reserva huérfana debe poder limpiarse como borrado idempotente.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM booking_reservations WHERE id = 51')->fetchColumn() === 0, 'El borrado no debe dejar la reserva fantasma en Agenda.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM booking_reservation_meta WHERE reservation_id = 51')->fetchColumn() === 0, 'La metadata debe seguir el borrado de su reserva.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM core_calendar_events WHERE id = 91')->fetchColumn() === 0, 'El evento de calendario proyectado debe borrarse junto con la reserva.');

echo "booking_delete_appointment_test: OK\n";
