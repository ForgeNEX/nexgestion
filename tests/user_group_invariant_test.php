<?php

declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "user_group_invariant_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$dbPath = sys_get_temp_dir() . '/crm-user-groups-' . bin2hex(random_bytes(6)) . '.sqlite';

putenv('DB_DRIVER=sqlite');
putenv('DB_PATH=' . $dbPath);
putenv('MIGRATIONS_AUTO_RUN=cli');

try {
    require $baseDir . '/db.php';
    $pdo = $GLOBALS['pdo'];

    $assert = static function (bool $condition, string $message): void {
        if (!$condition) {
            throw new RuntimeException($message);
        }
        echo '[PASS] ' . $message . PHP_EOL;
    };

    $orphans = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE group_id IS NULL OR group_id <= 0')->fetchColumn();
    $assert($orphans === 0, 'El bootstrap repara usuarios antiguos sin grupo.');

    $nullInsertBlocked = false;
    try {
        $pdo->exec("INSERT INTO users (group_id, name, email, password_hash) VALUES (NULL, 'Sin grupo', 'no-group@example.test', 'hash')");
    } catch (Throwable) {
        $nullInsertBlocked = true;
    }
    $assert($nullInsertBlocked, 'La base de datos bloquea altas de usuarios sin grupo.');

    $usersGroupId = (int) $pdo->query("SELECT id FROM groups WHERE name = 'Usuarios' LIMIT 1")->fetchColumn();
    $assert($usersGroupId > 0, 'Existe un grupo por defecto para usuarios reparados.');

    $deleteBlocked = false;
    $stmt = $pdo->prepare("INSERT INTO users (group_id, name, email, password_hash) VALUES (?, 'Grupo protegido', 'protected-group@example.test', 'hash')");
    $stmt->execute([$usersGroupId]);
    $updateBlocked = false;
    try {
        $pdo->prepare('UPDATE users SET group_id = NULL WHERE email = ?')->execute(['protected-group@example.test']);
    } catch (Throwable) {
        $updateBlocked = true;
    }
    $assert($updateBlocked, 'La base de datos bloquea ediciones que dejan al usuario sin grupo.');

    try {
        $pdo->prepare('DELETE FROM groups WHERE id = ?')->execute([$usersGroupId]);
    } catch (Throwable) {
        $deleteBlocked = true;
    }
    $assert($deleteBlocked, 'La clave foránea impide borrar grupos con usuarios asignados.');

    require_once $baseDir . '/src/Modulos/GestorModulos.php';
    $gestor = new App\Modulos\GestorModulos($pdo, $baseDir);
    $assert($gestor->puedeAccederModulo('crm_core', null) === false, 'Un usuario sin grupo no puede acceder a módulos.');
    $assert($gestor->tienePermiso('crm_core', 'permiso.inexistente', $usersGroupId) === false, 'Un permiso no sembrado se deniega por defecto.');
} finally {
    unset($GLOBALS['pdo'], $GLOBALS['nexgestion_db_bootstrapped']);
    if (is_file($dbPath)) {
        unlink($dbPath);
    }
}

echo "user_group_invariant_test: OK\n";
