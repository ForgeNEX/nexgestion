<?php
declare(strict_types=1);

$root = dirname(__DIR__);

if (!extension_loaded('pdo_sqlite')) {
    echo "booking_direct_agenda_contract_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE mod_booking_services (id INTEGER PRIMARY KEY, sort_order INTEGER, schedule_id INTEGER)');
$pdo->exec('CREATE TABLE booking_services (id INTEGER PRIMARY KEY, sort_order INTEGER)');
$pdo->exec('CREATE TABLE mod_booking_appointments (id INTEGER PRIMARY KEY, status TEXT)');
$pdo->exec('CREATE TABLE booking_reservations (id INTEGER PRIMARY KEY, status TEXT)');

$migration = (string) file_get_contents($root . '/db/migrations/sqlite/20260806_000138_booking_direct_meeting_reminders.sql');
foreach (array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $migration) ?: [])) as $statement) {
    $pdo->exec($statement);
}

$columnNames = static function (PDO $pdo, string $table): array {
    return array_values(array_column($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC), 'name'));
};

foreach (['mod_booking_services', 'booking_services'] as $table) {
    $columns = $columnNames($pdo, $table);
    $assert(in_array('meeting_channel', $columns, true), $table . ' debe guardar el canal de reunión.');
    $assert(in_array('meeting_link', $columns, true), $table . ' debe guardar el enlace de reunión.');
}
foreach (['mod_booking_appointments', 'booking_reservations'] as $table) {
    $columns = $columnNames($pdo, $table);
    foreach (['meeting_channel', 'meeting_link', 'reminder_windows', 'reminder_targets'] as $required) {
        $assert(in_array($required, $columns, true), $table . ' debe guardar ' . $required . '.');
    }
}

$pdo->exec('CREATE TABLE core_calendar_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_type TEXT NOT NULL,
    title TEXT NOT NULL,
    description TEXT NULL,
    location TEXT NULL,
    start_at TEXT NOT NULL,
    end_at TEXT NOT NULL,
    all_day INTEGER NOT NULL DEFAULT 0,
    color TEXT NULL,
    status TEXT NOT NULL DEFAULT \'active\',
    notify_policy TEXT NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    owner_user_id INTEGER NULL,
    context TEXT NULL,
    context_id INTEGER NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL
)');

require_once $root . '/src/Application/Service/CalendarService.php';
$calendar = new App\Application\Service\CalendarService($pdo);
$created = $calendar->createBookingBlock([
    'title' => 'Vacaciones',
    'start_at' => '2030-01-15 00:00',
    'end_at' => '2030-01-16 23:59',
    'all_day' => '1',
]);
$assert(($created['ok'] ?? false) === true, 'Debe poder crearse un bloqueo de booking desde el servicio de calendario.');
$block = $pdo->query("SELECT event_type, title, all_day FROM core_calendar_events WHERE id = " . (int) ($created['data']['id'] ?? 0))->fetch(PDO::FETCH_ASSOC);
$assert(($block['event_type'] ?? '') === 'booking_block', 'El bloqueo debe persistir como evento booking_block.');
$assert(($block['title'] ?? '') === 'Vacaciones' && (int) ($block['all_day'] ?? 0) === 1, 'El bloqueo debe conservar título y rango de día completo.');

$publicBook = (string) file_get_contents($root . '/actions/booking/public_book.php');
$panel = (string) file_get_contents($root . '/views/booking_panel.php');
$bookingService = (string) file_get_contents($root . '/src/Application/Service/BookingService.php');
$reminderCron = (string) file_get_contents($root . '/src/Automation/ReminderCron.php');
$createBlockAction = (string) file_get_contents($root . '/actions/booking/create_block.php');
$deleteBlockAction = (string) file_get_contents($root . '/actions/booking/delete_block.php');
$assert(str_contains($publicBook, "'status' => 'confirmed'"), 'La reserva pública debe solicitar estado confirmado.');
$assert(!str_contains($panel, 'Aceptar') && !str_contains($panel, 'Rechazar'), 'El panel no debe ofrecer aceptación o rechazo manual.');
$assert(str_contains($bookingService, 'Entrar en videollamada') && str_contains($bookingService, 'Videollamada'), 'La confirmación debe incluir CTA y URL de videollamada.');
$assert(str_contains($reminderCron, 'bookingGuestForEvent') && str_contains($reminderCron, 'booking_staff'), 'Los recordatorios deben cubrir invitado y staff de booking.');
$assert(str_contains($createBlockAction, "require_once __DIR__ . '/_guard.php'") && str_contains($deleteBlockAction, "require_once __DIR__ . '/_guard.php'"), 'Las mutaciones de bloqueos deben pasar por el guard de acciones.');

echo "booking_direct_agenda_contract_test: OK\n";
