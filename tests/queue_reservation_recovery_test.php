<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Queue/Worker.php';

use App\Queue\Worker;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE jobs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    queue TEXT NOT NULL,
    payload TEXT NOT NULL,
    attempts INTEGER NOT NULL DEFAULT 0,
    max_attempts INTEGER NOT NULL DEFAULT 3,
    available_at TEXT NOT NULL,
    reserved_at TEXT NULL,
    failed_at TEXT NULL
)');
$pdo->prepare('INSERT INTO jobs (queue, payload, available_at, reserved_at) VALUES (?, ?, ?, ?)')->execute([
    'email',
    '{}',
    date('Y-m-d H:i:s'),
    date('Y-m-d H:i:s', time() - 3600),
]);

$worker = new Worker($pdo, 'email');
$method = new ReflectionMethod(Worker::class, 'releaseStaleReservations');
$method->invoke($worker);

$reservedAt = $pdo->query('SELECT reserved_at FROM jobs WHERE id = 1')->fetchColumn();
if ($reservedAt !== null) {
    fwrite(STDERR, "La reserva caducada no se liberó.\n");
    exit(1);
}

echo "queue_reservation_recovery_test: OK\n";
