<?php

declare(strict_types=1);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE core_triggers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    action TEXT NOT NULL,
    action_params_json TEXT NULL,
    is_system INTEGER NOT NULL DEFAULT 0
)');
$pdo->exec("INSERT INTO core_triggers (name, action, action_params_json, is_system)
    VALUES ('Sistema: avisar tarea vencida', 'run_escalation', '{\"legacy\":true}', 1)");
$migrationPath = dirname(__DIR__) . '/db/migrations/sqlite/20260816_000203_stop_task_reminder_loops.sql';
$pdo->exec((string) file_get_contents($migrationPath));
$stored = $pdo->query("SELECT action_params_json FROM core_triggers WHERE name = 'Sistema: avisar tarea vencida'")->fetchColumn();
$decoded = json_decode((string) $stored, true, 512, JSON_THROW_ON_ERROR);
$steps = is_array($decoded['steps'] ?? null) ? $decoded['steps'] : [];
$lastParams = is_array($steps[2]['params'] ?? null) ? $steps[2]['params'] : [];
if (($steps[2]['action'] ?? '') !== 'escalate_task'
    || array_key_exists('escalation_due_minutes', $lastParams)
    || ($lastParams['_refresh_entity'] ?? '') !== 'task') {
    throw new RuntimeException('La migración debe escalar la prioridad sobre estado fresco sin reprogramar due_at.');
}

$mysqlSource = (string) file_get_contents(dirname(__DIR__) . '/db/migrations/mysql/20260816_000203_stop_task_reminder_loops.sql');
if (str_contains($mysqlSource, 'escalation_due_minutes') || !str_contains($mysqlSource, '"_refresh_entity":"task"')) {
    throw new RuntimeException('Las migraciones MySQL y SQLite deben conservar el mismo contrato anti-loop.');
}

echo "task_overdue_trigger_migration_test: OK\n";
