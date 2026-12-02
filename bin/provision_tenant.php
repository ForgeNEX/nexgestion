<?php
/**
 * Tenant provisioning bootstrap (CLI only).
 * Uso:
 * php bin/provision_tenant.php --admin-name="..." --admin-email="..." --admin-password="..."
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este script solo puede ejecutarse por CLI.\n");
    exit(1);
}

function provision_usage(): void
{
    $usage = <<<TXT
Uso:
  php bin/provision_tenant.php --admin-name="Nombre" --admin-email="correo@dominio.com" --admin-password="secreto123"

Opcionales:
  --db-driver=mysql|sqlite
  --db-host=127.0.0.1
  --db-port=3306
  --db-name=dbname
  --db-user=dbuser
  --db-pass=dbpass
  --db-path=/ruta/sqlite.db
  --write-env=1|0 (por defecto 0)

TXT;
    fwrite(STDERR, $usage);
}

function provision_quote_env_value($value): string
{
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    return '"' . addcslashes((string) $value, "\\\"\n\r\t$") . '"';
}

function provision_write_env(array $values): void
{
    $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    $existing = [];

    if (is_file($path)) {
        $raw = (string) @file_get_contents($path);
        $lines = preg_split('/\R/u', $raw) ?: [];
        foreach ($lines as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $parts = explode('=', $trimmed, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $k = trim($parts[0]);
            $v = trim($parts[1]);
            if ($k !== '') {
                $existing[$k] = $v;
            }
        }
    }

    foreach ($values as $key => $value) {
        $existing[(string) $key] = provision_quote_env_value($value);
    }

    $orderedKeys = [
        'CRM_INSTALLED',
        'APP_NAME',
        'APP_VERSION',
        'DB_DRIVER',
        'DB_HOST',
        'DB_PORT',
        'DB_NAME',
        'DB_USER',
        'DB_PASS',
        'DB_PATH',
    ];

    $lines = [];
    foreach ($orderedKeys as $k) {
        if (array_key_exists($k, $existing)) {
            $lines[] = $k . '=' . $existing[$k];
            unset($existing[$k]);
        }
    }
    foreach ($existing as $k => $v) {
        $lines[] = $k . '=' . $v;
    }

    $content = implode(PHP_EOL, $lines) . PHP_EOL;
    $result = @file_put_contents($path, $content);
    if ($result === false) {
        throw new RuntimeException('No se pudo escribir .env en ' . $path);
    }
}

$opts = getopt('', [
    'admin-name:',
    'admin-email:',
    'admin-password:',
    'db-driver::',
    'db-host::',
    'db-port::',
    'db-name::',
    'db-user::',
    'db-pass::',
    'db-path::',
    'write-env::',
]);

$adminName = trim((string) ($opts['admin-name'] ?? ''));
$adminEmail = trim((string) ($opts['admin-email'] ?? ''));
$adminPassword = (string) ($opts['admin-password'] ?? '');

if ($adminName === '' || $adminEmail === '' || $adminPassword === '') {
    provision_usage();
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

$writeEnvRaw = strtolower(trim((string) ($opts['write-env'] ?? '0')));
$writeEnv = in_array($writeEnvRaw, ['1', 'true', 'yes', 'on'], true);

$envChanges = [];
if ($writeEnv) {
    $envChanges = ['CRM_INSTALLED' => false];
    if (isset($opts['db-driver'])) {
        $envChanges['DB_DRIVER'] = $dbDriver;
    }
    if (isset($opts['db-host'])) {
        $envChanges['DB_HOST'] = (string) $opts['db-host'];
    }
    if (isset($opts['db-port'])) {
        $envChanges['DB_PORT'] = (string) $opts['db-port'];
    }
    if (isset($opts['db-name'])) {
        $envChanges['DB_NAME'] = (string) $opts['db-name'];
    }
    if (isset($opts['db-user'])) {
        $envChanges['DB_USER'] = (string) $opts['db-user'];
    }
    if (isset($opts['db-pass'])) {
        $envChanges['DB_PASS'] = (string) $opts['db-pass'];
    }
    if (isset($opts['db-path'])) {
        $envChanges['DB_PATH'] = (string) $opts['db-path'];
    }
}

try {
    if ($writeEnv) {
        provision_write_env($envChanges);
    }

    require dirname(__DIR__) . '/config.php';
    require dirname(__DIR__) . '/db.php';

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new RuntimeException('No se pudo inicializar PDO desde db.php');
    }

    // Si alguna migración falló, no continuar con provision "exitoso".
    try {
        $failedCountStmt = $pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE status = 'failed'");
        $failedCount = (int) ($failedCountStmt ? $failedCountStmt->fetchColumn() : 0);
        if ($failedCount > 0) {
            $detailStmt = $pdo->query("
                SELECT migration, error_message
                FROM schema_migrations
                WHERE status = 'failed'
                ORDER BY id DESC
                LIMIT 1
            ");
            $row = $detailStmt ? $detailStmt->fetch(PDO::FETCH_ASSOC) : null;
            $migration = (string) ($row['migration'] ?? 'desconocida');
            $errorMessage = trim((string) ($row['error_message'] ?? 'sin detalle'));
            throw new RuntimeException("Migraciones fallidas detectadas en {$migration}: {$errorMessage}");
        }
    } catch (PDOException $e) {
        // Si no existe estructura extendida de schema_migrations, continuamos como fallback.
    }

    $pdo->beginTransaction();

    $adminGroupId = (int) ($pdo->query("SELECT id FROM groups WHERE name = 'Administrador' LIMIT 1")->fetchColumn() ?: 0);
    if ($adminGroupId <= 0) {
        $insertGroup = $pdo->prepare('INSERT INTO groups (name, description) VALUES (:name, :description)');
        $insertGroup->execute([
            ':name' => 'Administrador',
            ':description' => 'Acceso total al sistema y configuración',
        ]);
        $adminGroupId = (int) $pdo->lastInsertId();
    }

    $passwordHash = password_hash($adminPassword, PASSWORD_DEFAULT);
    if (!is_string($passwordHash) || $passwordHash === '') {
        throw new RuntimeException('No se pudo generar hash de contraseña.');
    }

    $existingByEmailStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $existingByEmailStmt->execute([':email' => $adminEmail]);
    $existingId = (int) ($existingByEmailStmt->fetchColumn() ?: 0);

    if ($existingId > 0) {
        $update = $pdo->prepare("
            UPDATE users
            SET group_id = :group_id,
                name = :name,
                password_hash = :password_hash,
                status = 'active'
            WHERE id = :id
        ");
        $update->execute([
            ':group_id' => $adminGroupId,
            ':name' => $adminName,
            ':password_hash' => $passwordHash,
            ':id' => $existingId,
        ]);
    } else {
        $firstUserId = (int) ($pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0);
        if ($firstUserId > 0) {
            $update = $pdo->prepare("
                UPDATE users
                SET group_id = :group_id,
                    name = :name,
                    email = :email,
                    password_hash = :password_hash,
                    status = 'active'
                WHERE id = :id
            ");
            $update->execute([
                ':group_id' => $adminGroupId,
                ':name' => $adminName,
                ':email' => $adminEmail,
                ':password_hash' => $passwordHash,
                ':id' => $firstUserId,
            ]);
        } else {
            $insert = $pdo->prepare("
                INSERT INTO users (group_id, name, email, password_hash, status)
                VALUES (:group_id, :name, :email, :password_hash, 'active')
            ");
            $insert->execute([
                ':group_id' => $adminGroupId,
                ':name' => $adminName,
                ':email' => $adminEmail,
                ':password_hash' => $passwordHash,
            ]);
        }
    }

    $pdo->commit();

    // Materializa de una vez las filas de permisos de los grupos stock.
    //
    // Los grupos que este script crea en crudo -y los que crea db.php- se
    // insertan sin ninguna fila en module_group_permissions; hoy lo unico que
    // se las materializa es sincronizar(), y como los permisos fallan cerrado,
    // hasta entonces el tenant recien creado ensena un CRM en blanco. Medido
    // sobre sqlite con el bootstrap real: tras db.php los tres grupos stock
    // tienen 0 permisos y 0 accesos; despues de esta llamada, 157 permisos y 3
    // accesos cada uno -471 filas- a un coste de 521 sentencias, frente a las
    // 25 del estado estacionario. Sin esta linea esas 496 sentencias las paga
    // la primera peticion de lectura del tenant.
    //
    // Va aqui y no en db.php ni en una migracion SQL: este script corre una
    // sola vez y config.php ya ha cargado el autoloader. Y va DESPUES del
    // commit -para no meter la reconciliacion completa en la transaccion del
    // alta- pero ANTES de marcar CRM_INSTALLED, para que un tenant sin
    // permisos no se declare instalado.
    //
    // La purga de dispatchers publicos NO se dispara desde aqui:
    // GestorModulos::puedePurgarDispatchersPublicos() la descarta en CLI, que
    // es el unico SAPI en el que corre este script.
    (new App\Modulos\GestorModulos($pdo, dirname(__DIR__)))->sincronizar();

    if ($writeEnv) {
        provision_write_env(['CRM_INSTALLED' => true]);
    }
    fwrite(STDOUT, "Provision completado correctamente.\n");
    exit(0);
} catch (Throwable $e) {
    if (isset($pdo) && ($pdo instanceof PDO) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Provision fallido: " . $e->getMessage() . "\n");
    exit(1);
}
