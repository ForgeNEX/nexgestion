<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Application/Service/UserLifecycleService.php';

use App\Application\Service\UserLifecycleService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, name TEXT NOT NULL, created_at TEXT NOT NULL, FOREIGN KEY (group_id) REFERENCES groups(id))');
$pdo->exec('CREATE TABLE user_settings (user_id INTEGER NOT NULL, setting_key TEXT NOT NULL, setting_value TEXT NULL, UNIQUE(user_id, setting_key), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE)');
$pdo->exec('CREATE TABLE task_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, task_id INTEGER NOT NULL, user_id INTEGER NOT NULL, UNIQUE(task_id, user_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE)');
$pdo->exec('CREATE TABLE api_keys (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE webhook_endpoints (id INTEGER PRIMARY KEY AUTOINCREMENT, created_by INTEGER NOT NULL, name TEXT NOT NULL)');

$pdo->exec("INSERT INTO groups (id, name) VALUES (1, 'Administrador'), (2, 'Usuarios')");
$users = [
    [1, 1, 'Administrador principal', '2026-01-01 10:00:00'],
    [2, 2, 'Usuario destino', '2026-01-02 10:00:00'],
    [3, 2, 'Usuario a eliminar', '2026-01-03 10:00:00'],
];
$insertUser = $pdo->prepare('INSERT INTO users (id, group_id, name, created_at) VALUES (?, ?, ?, ?)');
foreach ($users as $user) {
    $insertUser->execute($user);
}

$pdo->exec("INSERT INTO user_settings (user_id, setting_key, setting_value) VALUES
    (2, 'theme', 'dark'), (3, 'theme', 'light'), (3, 'language', 'es')");
$pdo->exec('INSERT INTO task_assignments (task_id, user_id) VALUES (10, 2), (10, 3), (11, 3)');
$pdo->exec("INSERT INTO api_keys (user_id, name) VALUES (3, 'key-source')");
$pdo->exec("INSERT INTO webhook_endpoints (created_by, name) VALUES (3, 'webhook-source')");

$service = new UserLifecycleService($pdo);
$result = $service->deleteAndTransfer(3, 2, 1);
if (($result['ok'] ?? false) !== true) {
    throw new RuntimeException((string) ($result['error'] ?? 'La transferencia falló.'));
}

if ((int) $pdo->query('SELECT COUNT(*) FROM users WHERE id = 3')->fetchColumn() !== 0) {
    throw new RuntimeException('El usuario origen no fue eliminado.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM task_assignments WHERE user_id = 2')->fetchColumn() !== 2) {
    throw new RuntimeException('Las asignaciones no fueron fusionadas correctamente.');
}
if ((int) $pdo->query("SELECT COUNT(*) FROM user_settings WHERE user_id = 2 AND setting_key = 'language'")->fetchColumn() !== 1) {
    throw new RuntimeException('Las preferencias no duplicadas no fueron transferidas.');
}
if ((string) $pdo->query("SELECT setting_value FROM user_settings WHERE user_id = 2 AND setting_key = 'theme'")->fetchColumn() !== 'dark') {
    throw new RuntimeException('La preferencia existente del destino fue sobrescrita.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM api_keys WHERE user_id = 2')->fetchColumn() !== 1) {
    throw new RuntimeException('La clave API no fue transferida.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM webhook_endpoints WHERE created_by = 2')->fetchColumn() !== 1) {
    throw new RuntimeException('El webhook no fue transferido.');
}

$protected = $service->deleteAndTransfer(1, 2, 2);
if (($protected['ok'] ?? true) !== false || !str_contains((string) ($protected['error'] ?? ''), 'administrador principal')) {
    throw new RuntimeException('No se protegió al administrador principal.');
}

$self = $service->deleteAndTransfer(2, 1, 2);
if (($self['ok'] ?? true) !== false || !str_contains((string) ($self['error'] ?? ''), 'propio usuario')) {
    throw new RuntimeException('No se bloqueó la autoeliminación.');
}

echo "user_lifecycle_service_test: OK\n";
