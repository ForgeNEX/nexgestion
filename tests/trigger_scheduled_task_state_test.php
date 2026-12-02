<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Triggers/TriggerEngine.php';

use App\Triggers\TriggerEngine;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE tasks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    description TEXT NULL,
    status TEXT NOT NULL,
    priority TEXT NOT NULL,
    start_at TEXT NULL,
    due_at TEXT NULL,
    prospect_id INTEGER NULL,
    client_id INTEGER NULL,
    created_by_user_id INTEGER NULL,
    source_type TEXT NULL,
    source_id INTEGER NULL,
    automation_last_escalation_key TEXT NULL,
    updated_at DATETIME NULL
)');
$pdo->exec('CREATE TABLE automation_task_dispatches (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    source_type TEXT NOT NULL,
    source_id INTEGER NOT NULL,
    task_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(source_type, source_id)
)');
$pdo->exec("INSERT INTO tasks (id, title, status, priority) VALUES
    (42, 'Origen completado', 'realizada', 'media'),
    (43, 'Origen abierto', 'por_hacer', 'media')");

$engine = new TriggerEngine($pdo);
$payload = static function (int $taskId, string $title): array {
    return [
        'scheduled_action' => 'create_task',
        'scheduled_params' => [
            'title' => $title,
            'description' => 'Seguimiento diferido',
            'status' => 'por_hacer',
            'priority' => 'alta',
        ],
        'context_data' => [
            'event' => 'task.overdue',
            'task_id' => $taskId,
        ],
        'runtime' => ['execution_id' => 'scheduled-task-state-' . $taskId],
    ];
};

$closedResult = $engine->executeScheduledStep($payload(42, 'No debe crearse'));
if (($closedResult['status'] ?? '') !== 'no_op'
    || (int) $pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() !== 2) {
    throw new RuntimeException('Un paso diferido no debe crear seguimiento cuando la tarea origen ya terminó.');
}

$openResult = $engine->executeScheduledStep($payload(43, 'Seguimiento válido'));
if (($openResult['status'] ?? '') !== 'executed'
    || (int) $pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() !== 3) {
    throw new RuntimeException('La protección no debe bloquear el seguimiento de una tarea que continúa abierta.');
}

echo "trigger_scheduled_task_state_test: OK\n";
