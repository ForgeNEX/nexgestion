<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Tickets/ticket_bulk_selection.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)');
$pdo->exec('CREATE TABLE mod_tickets (id INTEGER PRIMARY KEY, subject TEXT, status TEXT, created_at TEXT, updated_at TEXT, client_id INTEGER, prospect_id INTEGER, guest_name TEXT, guest_email TEXT, guest_phone TEXT)');
$pdo->exec('CREATE TABLE ticket_tag_assignments (ticket_id INTEGER, tag_id INTEGER)');
$pdo->exec('CREATE TABLE ticket_staff_reads (ticket_id INTEGER, user_id INTEGER, read_at TEXT)');
$pdo->exec("INSERT INTO clients (id, name, email, phone) VALUES (1, 'Ana Cliente', 'ana@example.test', '600000001')");
$pdo->exec("INSERT INTO mod_tickets (id, subject, status, created_at, updated_at, client_id, prospect_id, guest_name, guest_email, guest_phone) VALUES
    (1, 'Factura pendiente', 'open', '2026-08-01 10:00:00', '2026-08-01 10:00:00', 1, 7, 'Ana', 'ana@example.test', '600000001'),
    (2, 'Consulta cerrada', 'closed', '2026-08-02 10:00:00', '2026-08-02 10:00:00', 1, 8, 'Ana', 'ana@example.test', '600000001'),
    (3, 'Factura respondida', 'answered_staff', '2026-08-03 10:00:00', '2026-08-03 10:00:00', 0, 7, 'Bea', 'bea@example.test', '600000002')");
$pdo->exec('INSERT INTO ticket_tag_assignments (ticket_id, tag_id) VALUES (1, 10), (2, 10), (3, 20)');
$pdo->exec("INSERT INTO ticket_staff_reads (ticket_id, user_id, read_at) VALUES (1, 4, '2026-08-01 10:00:00'), (2, 4, '2026-08-02 10:00:00')");

$page = tickets_bulk_selection_from_payload($pdo, ['scope' => 'page', 'ids' => '2,3,3'], 4);
$assert($page === ['scope' => 'page', 'ids' => [2, 3]], 'La selección de página acepta sólo IDs explícitos y únicos.');

$filtered = tickets_bulk_selection_from_payload($pdo, [
    'scope' => 'filtered',
    'filters' => json_encode(['q' => 'Factura', 'status_filter' => '', 'tag_ids' => [10]], JSON_THROW_ON_ERROR),
], 4);
$assert($filtered === ['scope' => 'filtered', 'ids' => [1]], 'La selección filtrada se reconstruye en servidor con búsqueda y etiquetas.');

$unread = tickets_bulk_selection_from_payload($pdo, [
    'scope' => 'filtered',
    'filters' => json_encode(['unread_only' => '1'], JSON_THROW_ON_ERROR),
], 4);
$assert($unread === ['scope' => 'filtered', 'ids' => [3]], 'La selección filtrada respeta el estado de lectura del usuario actual.');

$invalidRejected = false;
try {
    tickets_bulk_selection_from_payload($pdo, ['scope' => 'filtered', 'filters' => '{no-json}'], 4);
} catch (InvalidArgumentException) {
    $invalidRejected = true;
}
$assert($invalidRejected, 'La selección filtrada rechaza filtros no normalizables.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
