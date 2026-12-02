<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Automation/ReminderCron.php';

use App\Automation\ReminderCron;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(' 
    CREATE TABLE reminder_dispatches (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        reminder_scope TEXT NOT NULL,
        entity_id INTEGER NOT NULL,
        window_key TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (reminder_scope, entity_id, window_key)
    )
');

$cron = new ReminderCron($pdo);
$method = new ReflectionMethod(ReminderCron::class, 'acquireDedupe');

$first = $method->invoke($cron, 'task_reminder', 42, '1h');
$duplicate = $method->invoke($cron, 'task_reminder', 42, '1h');
$otherWindow = $method->invoke($cron, 'task_reminder', 42, '30m');

if ($first !== true || $duplicate !== false || $otherWindow !== true) {
    fwrite(STDERR, "La deduplicación de recordatorios no es estable.\n");
    exit(1);
}

$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, client_id INTEGER NULL)');
$pdo->exec('CREATE TABLE tasks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    due_at TEXT NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    created_by_user_id INTEGER NULL,
    status TEXT NOT NULL,
    reminder_policy TEXT NULL,
    reminder_windows TEXT NULL,
    reminder_targets TEXT NULL
)');
$pdo->exec('CREATE TABLE task_assignments (task_id INTEGER NOT NULL, user_id INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NULL,
    type TEXT NOT NULL,
    message TEXT NOT NULL,
    href TEXT NULL,
    idempotency_key TEXT NULL,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
$pdo->exec('CREATE UNIQUE INDEX uq_reminder_notifications_idempotency ON notifications (idempotency_key) WHERE idempotency_key IS NOT NULL');
$pdo->exec('CREATE TABLE notification_entities (notification_id INTEGER, entity_type TEXT, entity_id INTEGER)');
$pdo->exec('CREATE TABLE notification_deliveries (notification_id INTEGER, channel TEXT, status TEXT, delivered_at TEXT, provider_message TEXT)');
$pdo->exec('CREATE TABLE notification_attention (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    attention_key TEXT NOT NULL,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    state TEXT NOT NULL DEFAULT \'open\',
    snoozed_until TEXT NULL,
    last_notified_at TEXT NULL,
    resolved_at TEXT NULL,
    notification_id INTEGER NULL,
    revision INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(user_id, attention_key)
)');
$dueAt = (new DateTimeImmutable('now'))->modify('+20 minutes')->format('Y-m-d H:i:s');
$insertTask = $pdo->prepare("INSERT INTO tasks (id, title, due_at, status, reminder_policy) VALUES (7, 'Seguimiento urgente', :due_at, 'por_hacer', 'inherit')");
$insertTask->execute([':due_at' => $dueAt]);
$pdo->exec('INSERT INTO task_assignments (task_id, user_id) VALUES (7, 3)');
$GLOBALS['pdo'] = $pdo;

$processTasks = new ReflectionMethod(ReminderCron::class, 'processTasks');
$catchup = $processTasks->invoke(
    $cron,
    new DateTimeImmutable('now'),
    [1440 => '1d', 60 => '1h'],
    [1440 => '1d', 60 => '1h'],
    ['assignees'],
    20
);
if ((int) $pdo->query("SELECT COUNT(*) FROM reminder_dispatches WHERE reminder_scope = 'task_reminder' AND entity_id = 7")->fetchColumn() !== 2
    || (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn() !== 1) {
    throw new RuntimeException('La primera pasada tardía debe cerrar todas las ventanas vencidas pero emitir un único aviso urgente.');
}
if (count($catchup['email_digests'][3] ?? []) !== 1) {
    throw new RuntimeException('La ráfaga evitada debe producir como máximo una entrada de digest por tarea y destinatario.');
}

$source = (string) file_get_contents(dirname(__DIR__) . '/src/Automation/ReminderCron.php');
if (!str_contains($source, 'INSERT IGNORE INTO reminder_dispatches')) {
    fwrite(STDERR, "MySQL debe usar INSERT IGNORE para distinguir duplicados de nuevas marcas.\n");
    exit(1);
}
if (!str_contains($source, 'app_notify_attention(')
    || !str_contains($source, 'sendTaskReminderDigestEmails')
    || !str_contains($source, 'TASK_REMINDER_EMAIL_WINDOWS')) {
    fwrite(STDERR, "Los recordatorios de tareas deben agrupar correo y reutilizar una atención resoluble.\n");
    exit(1);
}

$migrationSource = (string) file_get_contents(dirname(__DIR__) . '/db/migrations/mysql/20260816_000203_stop_task_reminder_loops.sql');
if (str_contains($migrationSource, 'escalation_due_minutes')) {
    fwrite(STDERR, "El escalado por vencimiento no debe reprogramar la fecha de negocio de la tarea.\n");
    exit(1);
}

$automationSource = (string) file_get_contents(dirname(__DIR__) . '/src/Automation/AutomationEngine.php');
if (!str_contains($automationSource, 'INSERT IGNORE INTO automation_event_locks')
    || !str_contains($automationSource, 'AND expires_at <= NOW()')) {
    fwrite(STDERR, "El lock de eventos automáticos debe adquirir y renovar de forma atómica.\n");
    exit(1);
}
if (!str_contains($automationSource, "'event' => 'task.overdue'")
    || !str_contains($automationSource, "'cooldown_minutes' => 1440")) {
    fwrite(STDERR, "Las tareas vencidas deben notificarse como máximo una vez al día.\n");
    exit(1);
}

$moduleLifecycleSource = (string) file_get_contents(dirname(__DIR__) . '/src/Automation/ModuleLifecycleCron.php');
if (!str_contains($moduleLifecycleSource, 'INSERT IGNORE INTO settings')) {
    fwrite(STDERR, "Las automatizaciones de módulos deben deduplicar sus eventos diarios.\n");
    exit(1);
}

echo "reminder_dedupe_contract_test: OK\n";
