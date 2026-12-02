<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/actions/tareas/_task_utils.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE task_assignments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    task_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    assignment_source TEXT NOT NULL DEFAULT "manual",
    UNIQUE(task_id, user_id)
)');

tareas_sync_asignados($pdo, 18, [7, 3, 7]);
$saved = $pdo->query('SELECT user_id FROM task_assignments WHERE task_id = 18 ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN);
if (array_map('intval', $saved) !== [3, 7]) {
    fwrite(STDERR, "Las asignaciones no se persistieron de forma consistente.\n");
    exit(1);
}

tareas_sync_asignados($pdo, 18, [9]);
$replaced = $pdo->query('SELECT user_id FROM task_assignments WHERE task_id = 18 ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN);
if (array_map('intval', $replaced) !== [9]) {
    fwrite(STDERR, "La reasignación no sustituyó el conjunto anterior.\n");
    exit(1);
}

echo "task_assignment_persistence_test: OK\n";
