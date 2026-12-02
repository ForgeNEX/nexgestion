<?php

declare(strict_types=1);

/** @var list<array{user_id:int,message:string,meta:array<string,mixed>}> $sentNotifications */
$sentNotifications = [];
function core_notify(?int $userId, string $message, string $type = 'info', ?string $href = null, array $meta = []): void
{
    global $sentNotifications;
    $sentNotifications[] = [
        'user_id' => (int) $userId,
        'message' => $message,
        'meta' => $meta,
    ];
}

require_once dirname(__DIR__) . '/actions/tareas/_task_utils.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "task_group_membership_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, group_id INTEGER NULL)');
$pdo->exec('CREATE TABLE tasks (id INTEGER PRIMARY KEY, created_by_user_id INTEGER NULL)');
$pdo->exec('CREATE TABLE task_assignments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    task_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    assignment_source TEXT NOT NULL DEFAULT "manual",
    UNIQUE(task_id, user_id)
)');
$pdo->exec('CREATE TABLE task_group_assignments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    task_id INTEGER NOT NULL,
    group_id INTEGER NOT NULL,
    UNIQUE(task_id, group_id)
)');
$pdo->exec('CREATE TABLE task_notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    task_id INTEGER NULL,
    type TEXT NOT NULL,
    title TEXT NOT NULL,
    detail TEXT NOT NULL,
    href TEXT NOT NULL,
    created_by_user_id INTEGER NULL,
    is_read INTEGER NOT NULL,
    created_at TEXT NOT NULL
)');
$pdo->exec("INSERT INTO groups (id, name) VALUES (10, 'Comercial'), (20, 'Administrador')");
$pdo->exec('INSERT INTO users (id, group_id) VALUES (1, 10), (2, 10), (3, NULL), (4, NULL), (5, 20)');
$pdo->exec('INSERT INTO tasks (id, created_by_user_id) VALUES (70, 4)');

$effective = tareas_sync_miembros($pdo, 70, [3], [10]);
sort($effective, SORT_NUMERIC);
if ($effective !== [1, 2, 3]) {
    throw new RuntimeException('El grupo no se materializó como miembros efectivos.');
}

$sources = $pdo->query('SELECT user_id, assignment_source FROM task_assignments WHERE task_id = 70 ORDER BY user_id')->fetchAll(PDO::FETCH_KEY_PAIR);
if ($sources !== [1 => 'manual', 2 => 'manual', 3 => 'manual']) {
    throw new RuntimeException('Los miembros del grupo deben persistir como asignados directos.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM task_group_assignments WHERE task_id = 70')->fetchColumn() !== 0) {
    throw new RuntimeException('La tarea no debe quedar vinculada al grupo.');
}

foreach ([1, 2, 3, 4] as $userId) {
    if (!tareas_usuario_puede_operar($pdo, 70, $userId)) {
        throw new RuntimeException('Un miembro efectivo o creador no puede operar la tarea.');
    }
}
if (tareas_usuario_puede_operar($pdo, 70, 99)) {
    throw new RuntimeException('Un usuario ajeno no debe poder operar la tarea.');
}
if (!tareas_usuario_puede_operar($pdo, 70, 5)) {
    throw new RuntimeException('Un administrador debe poder operar cualquier tarea.');
}
if (tareas_requerir_miembro_operativo($pdo, 70, 99) === null) {
    throw new RuntimeException('Falta el bloqueo de solo lectura para usuario ajeno.');
}

tareas_push_notificaciones(
    $pdo,
    $effective,
    'task_assigned',
    'Tarea asignada',
    'Se te asignó una tarea de prueba.',
    'router.php?view=tareas&modo=lista&task_id=70',
    70,
    4,
    'urgent'
);
$notifiedIds = array_column($sentNotifications, 'user_id');
sort($notifiedIds, SORT_NUMERIC);
if ($notifiedIds !== [1, 2, 3]) {
    throw new RuntimeException('Los miembros materializados del grupo no recibieron la notificación de asignación.');
}
foreach ($sentNotifications as $notification) {
    if (($notification['meta']['delivery'] ?? '') !== 'urgent') {
        throw new RuntimeException('La asignación de tarea debe conservar la entrega urgente.');
    }
}

echo "task_group_membership_test: OK\n";
