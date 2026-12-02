<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Tickets/ticket_reads.php';

function ticket_dashboard_read_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE mod_tickets (
    id INTEGER PRIMARY KEY,
    subject TEXT,
    guest_name TEXT,
    guest_email TEXT,
    status TEXT,
    priority TEXT,
    updated_at TEXT
)");
$pdo->exec("INSERT INTO mod_tickets (id, subject, guest_name, guest_email, status, priority, updated_at) VALUES
    (1, 'Solicitud inicial', '', '', 'open', 'normal', '2026-09-10 09:00:00'),
    (2, '', 'Marta López', '', 'answered_customer', 'high', '2026-09-11 10:00:00'),
    (3, '', '', '', 'closed', 'low', '2026-09-12 11:00:00')");

$tickets = tickets_recent_for_staff($pdo, 2);

ticket_dashboard_read_assert(count($tickets) === 2, 'El read model respeta el límite solicitado.');
ticket_dashboard_read_assert((int) ($tickets[0]['id'] ?? 0) === 3 && (int) ($tickets[1]['id'] ?? 0) === 2, 'Los tickets recientes se ordenan por última actualización descendente.');
ticket_dashboard_read_assert((string) ($tickets[1]['title'] ?? '') === 'Marta López', 'El título usa el contacto como fallback cuando el asunto está vacío.');
ticket_dashboard_read_assert((string) ($tickets[0]['title'] ?? '') === '#3', 'El título cae al identificador estable cuando no hay asunto ni contacto.');
ticket_dashboard_read_assert((string) ($tickets[0]['updated_at'] ?? '') === '12/09/2026 11:00', 'El read model entrega una fecha lista para una lista compacta.');

echo "OK ticket dashboard read\n";
