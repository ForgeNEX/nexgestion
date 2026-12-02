<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Automation/AutomationEngine.php';

use App\Automation\AutomationEngine;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE automation_event_locks (
    lock_key TEXT PRIMARY KEY,
    expires_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
)');

$engine = new AutomationEngine($pdo);
$method = new ReflectionMethod(AutomationEngine::class, 'acquireLock');

$first = $method->invoke($engine, 'evt:test-task-42', 180);
$duplicate = $method->invoke($engine, 'evt:test-task-42', 180);
$pdo->prepare("UPDATE automation_event_locks SET expires_at = DATETIME('now', '-1 minute') WHERE lock_key = ?")
    ->execute(['evt:test-task-42']);
$renewed = $method->invoke($engine, 'evt:test-task-42', 180);

if ($first !== true || $duplicate !== false || $renewed !== true) {
    fwrite(STDERR, "El lock de eventos no deduplica ni renueva correctamente.\n");
    exit(1);
}

echo "automation_event_lock_test: OK\n";
