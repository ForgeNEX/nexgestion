<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Triggers/TriggerEngine.php';

use App\Triggers\TriggerEngine;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, client_id INTEGER NULL)');
$pdo->exec('
    CREATE TABLE tasks (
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
    )
');
$pdo->exec('
    CREATE TABLE automation_task_dispatches (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        source_type TEXT NOT NULL,
        source_id INTEGER NOT NULL,
        task_id INTEGER NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(source_type, source_id)
    )
');

$engine = new TriggerEngine($pdo);
$method = new ReflectionMethod(TriggerEngine::class, 'actionCreateTask');

$params = [
    'title' => 'Escalar tarea vencida: Llamar al cliente',
    'description' => 'No hubo reacción tras el aviso inicial. Revisar seguimiento manual.',
    'status' => 'por_hacer',
    'priority' => 'alta',
    'source_type' => 'automation_task_overdue',
    'source_id' => '42',
];
$context = [
    'event' => 'task.overdue',
    'task_id' => 42,
    'title' => 'Llamar al cliente',
];

$first = $method->invoke($engine, $params, $context);
$duplicate = $method->invoke($engine, $params, $context);

if (($first['status'] ?? '') !== 'executed' || ($duplicate['status'] ?? '') !== 'no_op') {
    throw new RuntimeException('Un paso create_task automático debe ser idempotente.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() !== 1) {
    throw new RuntimeException('La repetición del job creó más de una tarea automática.');
}
$originalDueAt = '2026-08-15 12:00:00';
$pdo->prepare('UPDATE tasks SET due_at = :due_at')->execute([':due_at' => $originalDueAt]);

$escalationParams = $params + [
    'existing_task_policy' => 'escalate',
    'priority' => 'alta',
    'escalation_due_minutes' => 120,
];
$escalationContext = $context + ['event_id' => 1001];
$escalated = $method->invoke($engine, $escalationParams, $escalationContext);
$escalationDuplicate = $method->invoke($engine, $escalationParams, $escalationContext);
if (($escalated['status'] ?? '') !== 'executed' || ($escalationDuplicate['status'] ?? '') !== 'no_op') {
    throw new RuntimeException('Una tarea automática abierta debe escalarse una sola vez por evento.');
}
if ((int) $pdo->query("SELECT COUNT(*) FROM tasks WHERE source_type = 'automation_task_overdue'")->fetchColumn() !== 1) {
    throw new RuntimeException('El escalado de una tarea abierta creó otra tarea.');
}
if ((string) $pdo->query('SELECT automation_last_escalation_key FROM tasks LIMIT 1')->fetchColumn() !== 'event:1001') {
    throw new RuntimeException('El escalado no conservó la clave idempotente.');
}
if ((string) $pdo->query('SELECT due_at FROM tasks LIMIT 1')->fetchColumn() !== $originalDueAt) {
    throw new RuntimeException('Escalar una tarea vencida no debe mover su fecha de vencimiento y reactivar el ciclo de recordatorios.');
}

$stored = $pdo->query('SELECT source_type, source_id FROM tasks LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
if (($stored['source_type'] ?? '') !== 'automation_task_overdue' || (int) ($stored['source_id'] ?? 0) !== 42) {
    throw new RuntimeException('La tarea automática no conservó su origen idempotente.');
}

$derive = new ReflectionMethod(TriggerEngine::class, 'deriveTaskAutomationSource');
$stableInactivity = $derive->invoke($engine, 'prospect.inactive_72h', [
    'prospect_id' => 77,
    'days_inactive' => 45,
], 0);
if ($stableInactivity !== ['automation_prospect_inactivity', 77]) {
    throw new RuntimeException('La inactividad debe conservar una identidad estable por prospecto.');
}

$pdo->prepare('INSERT INTO tasks (title, description, status, priority, source_type, source_id) VALUES (?, ?, ?, ?, ?, ?)')->execute([
    'Caso cerrado',
    'Ya resuelto',
    'realizada',
    'alta',
    'automation_prospect_inactivity',
    77,
]);
$completedResult = $method->invoke($engine, [
    'title' => 'Caso cerrado',
    'description' => 'Ya resuelto',
    'status' => 'por_hacer',
    'priority' => 'alta',
    'source_type' => 'automation_prospect_inactivity',
    'source_id' => '77',
    'existing_task_policy' => 'escalate',
], [
    'event' => 'on_prospect_inactivity_risk',
    'prospect_id' => 77,
    'event_id' => 1002,
]);
if (($completedResult['status'] ?? '') !== 'no_op') {
    throw new RuntimeException('Una tarea automática completada no debe recrearse por el mismo caso.');
}

$legacyParams = [
    'title' => 'Escalar tarea vencida: Legacy',
    'description' => 'No hubo reacción tras el aviso inicial. Revisar seguimiento manual.',
    'status' => 'por_hacer',
    'priority' => 'alta',
];
$legacyContext = [
    'event' => 'task.overdue',
    'task_id' => 99,
    'title' => 'Legacy',
];
$pdo->prepare('INSERT INTO tasks (title, description, status, priority) VALUES (?, ?, ?, ?)')->execute([
    $legacyParams['title'],
    $legacyParams['description'],
    'por_hacer',
    'alta',
]);
$legacyDuplicate = $method->invoke($engine, $legacyParams, $legacyContext);
if (($legacyDuplicate['status'] ?? '') !== 'no_op') {
    throw new RuntimeException('Un job histórico de vencimiento volvió a duplicar una tarea legacy.');
}

$ticketParams = [
    'title' => 'Revisar ticket nuevo #{ticket_id}',
    'description' => 'Ticket entrante pendiente de primera acción.',
    'status' => 'por_hacer',
    'priority' => 'alta',
];
$ticketContext = [
    'event' => 'ticket.created',
    'ticket_id' => 7,
    'ticket_message' => 'Nuevo ticket',
];
$ticketFirst = $method->invoke($engine, $ticketParams, $ticketContext);
$ticketDuplicate = $method->invoke($engine, $ticketParams, $ticketContext);
if (($ticketFirst['status'] ?? '') !== 'executed' || ($ticketDuplicate['status'] ?? '') !== 'no_op') {
    throw new RuntimeException('Un ticket creado repetido no quedó protegido por su identidad automática.');
}
if ((int) $pdo->query("SELECT COUNT(*) FROM automation_task_dispatches WHERE source_type = 'automation_ticket_followup'")->fetchColumn() !== 1) {
    throw new RuntimeException('La reserva atómica de despacho no se conservó para el ticket.');
}

$replyParams = [
    'title' => 'Responder ticket #{ticket_id}',
    'description' => 'El cliente ha vuelto a escribir: {ticket_message}',
    'status' => 'por_hacer',
    'priority' => 'alta',
    'existing_task_policy' => 'escalate',
    'escalation_due_minutes' => 1440,
];
$replyContext = [
    'event' => 'ticket.customer_replied',
    'ticket_id' => 7,
    'ticket_message_id' => 12,
    'ticket_message' => 'Primera respuesta',
];
$replyFirst = $method->invoke($engine, $replyParams, $replyContext);
$replyDuplicate = $method->invoke($engine, $replyParams, $replyContext);
$replySecond = $method->invoke($engine, $replyParams, array_merge($replyContext, [
    'ticket_message_id' => 13,
    'ticket_message' => 'Segunda respuesta',
]));
if (($replyFirst['status'] ?? '') !== 'executed' || ($replyDuplicate['status'] ?? '') !== 'no_op' || ($replySecond['status'] ?? '') !== 'no_op') {
    throw new RuntimeException('Las respuestas de ticket deben reutilizar el seguimiento activo del ticket.');
}

echo "trigger_task_idempotency_test: OK\n";
