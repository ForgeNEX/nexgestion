<?php
/**
 * Restablece la contraseña de un administrador existente del tenant (CLI only).
 * Nunca crea usuarios ni aplica el cambio a otro usuario por aproximación.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este script solo puede ejecutarse por CLI.\n");
    exit(1);
}

function reset_admin_usage(): void
{
    fwrite(STDERR, <<<TXT
Uso:
  php bin/reset_tenant_admin_password.php --admin-email="correo@dominio.com" --admin-password="secreto123"

Opcionales:
  --db-driver=mysql|sqlite
  --db-host=127.0.0.1
  --db-port=3306
  --db-name=dbname
  --db-user=dbuser
  --db-pass=dbpass
  --db-path=/ruta/sqlite.db

TXT);
}

$opts = getopt('', [
    'admin-email:',
    'admin-password:',
    'db-driver::',
    'db-host::',
    'db-port::',
    'db-name::',
    'db-user::',
    'db-pass::',
    'db-path::',
]);

$adminEmail = trim((string) ($opts['admin-email'] ?? ''));
$adminPassword = (string) ($opts['admin-password'] ?? '');
if ($adminEmail === '' || $adminPassword === '') {
    reset_admin_usage();
    exit(1);
}
if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Email de admin inválido.\n");
    exit(1);
}
if (strlen($adminPassword) < 8) {
    fwrite(STDERR, "La contraseña del admin debe tener al menos 8 caracteres.\n");
    exit(1);
}

$dbDriver = strtolower(trim((string) ($opts['db-driver'] ?? 'mysql')));
if (!in_array($dbDriver, ['mysql', 'sqlite'], true)) {
    fwrite(STDERR, "db-driver inválido. Usa mysql o sqlite.\n");
    exit(1);
}

// Los valores enviados por el orquestador tienen prioridad sobre el .env del contenedor.
$envOverrides = [
    'DB_DRIVER' => $dbDriver,
    'DB_HOST' => (string) ($opts['db-host'] ?? ''),
    'DB_PORT' => (string) ($opts['db-port'] ?? ''),
    'DB_NAME' => (string) ($opts['db-name'] ?? ''),
    'DB_USER' => (string) ($opts['db-user'] ?? ''),
    'DB_PASS' => (string) ($opts['db-pass'] ?? ''),
    'DB_PATH' => (string) ($opts['db-path'] ?? ''),
];
foreach ($envOverrides as $key => $value) {
    if ($value !== '') {
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

try {
    require dirname(__DIR__) . '/config.php';
    require dirname(__DIR__) . '/db.php';
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new RuntimeException('No se pudo inicializar PDO desde db.php');
    }

    $stmt = $pdo->prepare(
        "SELECT u.id
         FROM users u
         INNER JOIN groups g ON g.id = u.group_id
         WHERE g.name = 'Administrador'
           AND LOWER(u.email) = LOWER(:email)
           AND u.status = 'active'
         LIMIT 1"
    );
    $stmt->execute([':email' => $adminEmail]);
    $userId = (int) ($stmt->fetchColumn() ?: 0);
    if ($userId <= 0) {
        throw new RuntimeException('No existe un administrador activo con ese email.');
    }

    $update = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id AND status = \'active\'');
    $update->execute([
        ':password_hash' => password_hash($adminPassword, PASSWORD_DEFAULT),
        ':id' => $userId,
    ]);
    if ($update->rowCount() !== 1) {
        throw new RuntimeException('No se pudo actualizar la contraseña del administrador.');
    }
    fwrite(STDOUT, "Contraseña de administrador restablecida.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
