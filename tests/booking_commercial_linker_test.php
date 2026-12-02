<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "booking_commercial_linker_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, prospect_type TEXT, email TEXT, phone TEXT, source TEXT, status TEXT, avatar_seed TEXT)');
$pdo->exec('CREATE TABLE booking_reservations (id INTEGER PRIMARY KEY, guest_name TEXT, guest_email TEXT, guest_phone TEXT, client_id INTEGER NULL, prospect_id INTEGER NULL, updated_at TEXT)');
$pdo->exec('CREATE TABLE booking_reservation_meta (id INTEGER PRIMARY KEY AUTOINCREMENT, reservation_id INTEGER, meta_key TEXT, meta_value TEXT, created_at TEXT, updated_at TEXT)');

$pdo->exec("INSERT INTO clients (id, name, email) VALUES (1, 'Cliente existente', 'cliente@example.test')");
$pdo->exec("INSERT INTO prospects (id, name, prospect_type, email, source, status) VALUES (7, 'Lead existente', 'persona', 'lead@example.test', 'Importación', 'nuevo')");
$pdo->exec("INSERT INTO prospects (id, name, prospect_type, email, source, status) VALUES (8, 'Duplicado A', 'persona', 'duplicado@example.test', 'Importación', 'nuevo')");
$pdo->exec("INSERT INTO prospects (id, name, prospect_type, email, source, status) VALUES (9, 'Duplicado B', 'persona', 'duplicado@example.test', 'Importación', 'nuevo')");
$insertReservation = $pdo->prepare('INSERT INTO booking_reservations (id, guest_name, guest_email, guest_phone) VALUES (:id, :name, :email, :phone)');
foreach ([
    [1, 'Nombre cliente', ' CLIENTE@example.test ', '600111222'],
    [2, 'Nombre lead', 'lead@example.test', '600333444'],
    [3, 'Nueva reserva', 'nueva@example.test', '600555666'],
    [4, 'Ambigua', 'duplicado@example.test', '600777888'],
] as [$id, $name, $email, $phone]) {
    $insertReservation->execute([':id' => $id, ':name' => $name, ':email' => $email, ':phone' => $phone]);
}

$linker = new App\Booking\BookingCommercialLinker($pdo);
$client = $linker->linkReservation(1);
$existing = $linker->linkReservation(2);
$created = $linker->linkReservation(3);
$ambiguous = $linker->linkReservation(4);

$assert($client['client_id'] === 1 && $client['prospect_id'] === 0, 'El cliente por email tiene prioridad sobre cualquier prospecto.');
$assert($existing['client_id'] === 0 && $existing['prospect_id'] === 7 && !$existing['created_prospect'], 'Un prospecto único existente se vincula sin duplicarlo.');
$assert($created['prospect_id'] > 0 && $created['created_prospect'], 'Una reserva sin coincidencia crea un prospecto.');
$newProspect = $pdo->query("SELECT prospect_type, source, status, email, phone FROM prospects WHERE id = " . (int) $created['prospect_id'])->fetch(PDO::FETCH_ASSOC);
$assert(($newProspect['prospect_type'] ?? '') === 'persona' && ($newProspect['source'] ?? '') === 'Reservas online' && ($newProspect['status'] ?? '') === 'nuevo', 'El prospecto creado conserva el contrato comercial de reservas.');
$assert(($newProspect['email'] ?? '') === 'nueva@example.test' && ($newProspect['phone'] ?? '') === '600555666', 'El prospecto creado conserva los datos introducidos en la reserva.');
$assert($ambiguous['needs_review'] && $ambiguous['client_id'] === 0 && $ambiguous['prospect_id'] === 0, 'Una coincidencia ambigua no se enlaza ni crea silenciosamente.');
$review = $pdo->query("SELECT meta_value FROM booking_reservation_meta WHERE reservation_id = 4 AND meta_key = 'commercial_link_review'")->fetchColumn();
$assert($review === 'ambiguous_prospect_email', 'La ambigüedad queda marcada para revisión operativa.');
$again = $linker->linkReservation(3);
$assert($again['prospect_id'] === $created['prospect_id'] && !$again['created_prospect'], 'El vínculo es idempotente al reintentar la misma reserva.');

$projector = (string) file_get_contents(dirname(__DIR__) . '/src/Booking/BookingReservationProjector.php');
$assert(str_contains($projector, 'prospect_id = :prospect_id') && str_contains($projector, 'existingCommercialLink'), 'El proyector conserva y replica la relación comercial hacia Calendario.');

echo "booking_commercial_linker_test: OK\n";
