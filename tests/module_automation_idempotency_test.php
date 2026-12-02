<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Automation/ModuleAutomationService.php';
require_once dirname(__DIR__) . '/src/Queue/JobDispatcher.php';

use App\Automation\ModuleAutomationService;
use App\Queue\JobDispatcher;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE tasks (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, description TEXT, status TEXT, priority TEXT, start_at TEXT, due_at TEXT, prospect_id INTEGER, client_id INTEGER, created_by_user_id INTEGER, source_type TEXT, source_id INTEGER, updated_at TEXT)');
$pdo->exec('CREATE TABLE core_notes (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, content TEXT, category TEXT, source_type TEXT, source_module TEXT, source_ref TEXT, is_editable INTEGER, client_id INTEGER, prospect_id INTEGER, task_id INTEGER, created_by_user_id INTEGER, automation_key TEXT UNIQUE, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE core_calendar_events (id INTEGER PRIMARY KEY AUTOINCREMENT, event_type TEXT, title TEXT, description TEXT, start_at TEXT, end_at TEXT, color TEXT, status TEXT, client_id INTEGER, prospect_id INTEGER, owner_user_id INTEGER, context TEXT, context_id INTEGER, automation_key TEXT UNIQUE, updated_at TEXT)');
$pdo->exec('CREATE TABLE jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue TEXT, payload TEXT, max_attempts INTEGER, available_at TEXT, idempotency_key TEXT UNIQUE)');

$automation = new ModuleAutomationService($pdo);
$taskPayload = [
    'title' => 'Vencimiento licencia',
    'description' => 'Seguimiento',
    'priority' => 'media',
    'due_at' => '2030-01-01',
    'source_type' => 'automation_license',
    'source_id' => 7,
    'existing_task_policy' => 'escalate',
    'escalation_due_minutes' => 1440,
];
$taskId = $automation->createTask($taskPayload);
$sameTaskId = $automation->createTask(array_merge($taskPayload, ['priority' => 'alta']));
if ($taskId !== $sameTaskId || (int) $pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() !== 1) {
    throw new RuntimeException('Una tarea modular repetida debe reutilizar su identidad.');
}
if ((string) $pdo->query('SELECT priority FROM tasks LIMIT 1')->fetchColumn() !== 'alta') {
    throw new RuntimeException('La repetición de una tarea abierta debe elevar la prioridad.');
}

$notePayload = [
    'title' => 'Licencia',
    'content' => 'Vence pronto',
    'category' => 'IT',
    'source_module' => 'informatica_ti',
    'source_ref' => 'license:7',
    'automation_key' => 'it:license:7:assigned',
];
$noteId = $automation->createNote($notePayload);
$sameNoteId = $automation->createNote(array_merge($notePayload, ['content' => 'Vencimiento actualizado']));
if ($noteId !== $sameNoteId || (int) $pdo->query('SELECT COUNT(*) FROM core_notes')->fetchColumn() !== 1) {
    throw new RuntimeException('Una nota modular repetida debe reutilizar su identidad.');
}

$eventPayload = [
    'title' => 'Revisión',
    'start_at' => '2030-01-01 09:00:00',
    'end_at' => '2030-01-01 09:30:00',
    'automation_key' => 'it:license:7:expiry',
];
$eventId = $automation->createCalendarEvent($eventPayload);
$sameEventId = $automation->createCalendarEvent(array_merge($eventPayload, ['title' => 'Revisión actualizada']));
if ($eventId !== $sameEventId || (int) $pdo->query('SELECT COUNT(*) FROM core_calendar_events')->fetchColumn() !== 1) {
    throw new RuntimeException('Un evento modular repetido debe reutilizar su identidad.');
}

$dispatcher = new JobDispatcher($pdo);
$jobId = $dispatcher->dispatch('DemoJob', ['version' => 1], 10, 'default', 3, 'automation:test:7');
$sameJobId = $dispatcher->dispatch('DemoJob', ['version' => 2], 10, 'default', 3, 'automation:test:7');
if ($jobId !== $sameJobId || (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn() !== 1) {
    throw new RuntimeException('Un job automático repetido debe reutilizar su identidad.');
}

echo "module_automation_idempotency_test: OK\n";
