<?php

declare(strict_types=1);

use App\Application\Service\TaskService;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "task_create_contract_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/src/Webhook/CoreWebhookService.php';
require_once dirname(__DIR__) . '/src/Application/Service/TaskService.php';

$adapters = [
    'web' => dirname(__DIR__) . '/actions/tareas/create.php',
    'rest' => dirname(__DIR__) . '/api/resources/TasksResource.php',
    'agent' => dirname(__DIR__) . '/src/Agent/AgentActionService.php',
];
foreach ($adapters as $name => $path) {
    $source = (string) file_get_contents($path);
    if (!str_contains($source, '->create(') || !str_contains($source, 'TaskService')) {
        throw new RuntimeException('El adaptador ' . $name . ' no delega en el contrato TaskService.');
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT, group_id INTEGER NULL)');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)');
$pdo->exec('CREATE TABLE task_steps (id INTEGER PRIMARY KEY, slug TEXT NOT NULL, is_active INTEGER NOT NULL, sort_order INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE tasks (
    id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, description TEXT, status TEXT, priority TEXT,
    start_at TEXT, due_at TEXT, prospect_id INTEGER, client_id INTEGER, category_id INTEGER, step_id INTEGER,
    media_id INTEGER, created_by_user_id INTEGER, task_kind TEXT, reminder_policy TEXT, reminder_windows TEXT,
    reminder_targets TEXT, related_prospect_name TEXT, related_client_name TEXT
)');
$pdo->exec('CREATE TABLE task_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, task_id INTEGER, user_id INTEGER, assignment_source TEXT NOT NULL DEFAULT "manual", UNIQUE(task_id, user_id))');
$pdo->exec('CREATE TABLE task_labels (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE, color TEXT)');
$pdo->exec('CREATE TABLE task_label_assignments (task_id INTEGER, label_id INTEGER, UNIQUE(task_id, label_id))');
$pdo->exec('CREATE TABLE task_notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, task_id INTEGER, type TEXT, title TEXT, detail TEXT, href TEXT, created_by_user_id INTEGER, is_read INTEGER, created_at TEXT)');
$pdo->exec("INSERT INTO groups (id, name) VALUES (10, 'Comercial')");
$pdo->exec("INSERT INTO users (id, name, group_id) VALUES (1, 'Creador', 10), (2, 'Asignado', 10)");
$pdo->exec("INSERT INTO task_steps (id, slug, is_active, sort_order) VALUES (1, 'por_hacer', 1, 1)");

$service = new TaskService($pdo);
$invalid = $service->create(['title' => 'No válida', 'due_date' => '2026-08-01'], 1);
if (($invalid['status'] ?? 0) !== 422 || !str_contains((string) ($invalid['error'] ?? ''), 'due_at')) {
    throw new RuntimeException('El contrato debe rechazar aliases de fecha no documentados.');
}

$result = $service->create([
    'title' => 'Llamar a cliente',
    'due_at' => '2026-08-01T10:00',
    'task_kind' => 'standard',
    'reminder_policy' => 'custom',
    'reminder_windows' => ['1h'],
    'reminder_targets' => ['assignees'],
    'new_labels' => 'seguimiento',
    'group_ids' => [10],
], 1, 'Creador');
if (!($result['ok'] ?? false)) {
    throw new RuntimeException('La creación canónica de tarea falló.');
}

$taskId = (int) ($result['data']['task_id'] ?? 0);
$task = $pdo->query('SELECT due_at, reminder_policy, reminder_windows FROM tasks WHERE id = ' . $taskId)->fetch(PDO::FETCH_ASSOC) ?: [];
if (($task['due_at'] ?? '') !== '2026-08-01 10:00:00' || ($task['reminder_policy'] ?? '') !== 'custom') {
    throw new RuntimeException('La creación canónica no persistió el vencimiento y los recordatorios.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM task_assignments WHERE task_id = ' . $taskId)->fetchColumn() !== 2) {
    throw new RuntimeException('La asignación por grupo no se materializó.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM task_label_assignments WHERE task_id = ' . $taskId)->fetchColumn() !== 1) {
    throw new RuntimeException('Las etiquetas no se sincronizaron desde el contrato común.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM task_notifications WHERE task_id = ' . $taskId . ' AND user_id = 2')->fetchColumn() !== 1) {
    throw new RuntimeException('La tarea creada por API/agente debe notificar a los asignados, excepto al creador.');
}

echo "task_create_contract_test: OK\n";
