<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Database\MigrationRunner;

$method = new ReflectionMethod(MigrationRunner::class, 'migrationChecksum');
$method->setAccessible(true);

$lf = "CREATE TABLE sample (id INTEGER);\nINSERT INTO sample VALUES (1);\n";
$crlf = str_replace("\n", "\r\n", $lf);
$lfChecksum = $method->invoke(null, $lf);
$crlfChecksum = $method->invoke(null, $crlf);
if (!is_string($lfChecksum) || $lfChecksum !== $crlfChecksum) {
    throw new RuntimeException('El checksum de migraciones debe ser estable entre LF y CRLF.');
}

$root = dirname(__DIR__);
$legacyMysql = (string) file_get_contents($root . '/db/migrations/mysql/20260601_000085_grant_booking_to_usuarios.sql');
$legacySqlite = (string) file_get_contents($root . '/db/migrations/sqlite/20260601_000085_grant_booking_to_usuarios.sql');
foreach ([$legacyMysql, $legacySqlite] as $legacy) {
    if (str_contains($legacy, "INSERT INTO modules")) {
        throw new RuntimeException('Una migración ya aplicada no debe contener cambios añadidos posteriormente.');
    }
}

foreach (['mysql', 'sqlite'] as $driver) {
    $followUp = $root . '/db/migrations/' . $driver . '/20260731_000130_ensure_booking_module_registration.sql';
    if (!is_file($followUp) || !str_contains((string) file_get_contents($followUp), "INSERT INTO modules")) {
        throw new RuntimeException('Falta la migración correctiva de registro de Booking para ' . $driver . '.');
    }

    $checksumRepair = $root . '/db/migrations/' . $driver . '/20260804_000131_reconcile_booking_migration_checksum.sql';
    $checksumRepairSql = is_file($checksumRepair) ? (string) file_get_contents($checksumRepair) : '';
    $expectedCurrentChecksum = $driver === 'mysql'
        ? 'd91493262a8fd61d7bd2ff40f2a530746a84c79a9c48679bcbd19eaa2c874afc'
        : '916dded9261d5682fd4844a0ec0e603a512884a2641311a14d48e706652e3319';
    if (!is_file($checksumRepair) || !str_contains($checksumRepairSql, 'schema_migrations') || !str_contains($checksumRepairSql, $expectedCurrentChecksum)) {
        throw new RuntimeException('Falta la reparación de checksum histórica para ' . $driver . '.');
    }
}

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, first_name TEXT)');
    $tmpRoot = sys_get_temp_dir() . '/nexgestion-migration-contract-' . bin2hex(random_bytes(5));
    mkdir($tmpRoot . '/sqlite', 0777, true);
    $tmpMigration = $tmpRoot . '/sqlite/20260731_000001_duplicate_safe.sql';
    file_put_contents($tmpMigration, "ALTER TABLE clients ADD COLUMN first_name TEXT;\nALTER TABLE clients ADD COLUMN IF NOT EXISTS last_name TEXT;\n");

    MigrationRunner::applyPending($pdo, 'sqlite', $tmpRoot);
    $columns = $pdo->query('PRAGMA table_info(clients)')->fetchAll(PDO::FETCH_ASSOC);
    $columnNames = array_column($columns, 'name');
    $status = (string) $pdo->query("SELECT status FROM schema_migrations WHERE migration = '20260731_000001_duplicate_safe.sql'")->fetchColumn();
    unlink($tmpMigration);
    rmdir($tmpRoot . '/sqlite');
    rmdir($tmpRoot);

    if (!in_array('last_name', $columnNames, true) || $status !== 'applied') {
        throw new RuntimeException('SQLite debe tolerar columnas ya presentes al instalar un esquema actual.');
    }

    $currentMigration = (string) file_get_contents($root . '/db/migrations/sqlite/20260601_000085_grant_booking_to_usuarios.sql');
    $currentChecksum = (string) $method->invoke(null, $currentMigration);
    $repairRoot = sys_get_temp_dir() . '/nexgestion-checksum-repair-' . bin2hex(random_bytes(5));
    mkdir($repairRoot . '/sqlite', 0777, true);
    copy($root . '/db/migrations/sqlite/20260804_000131_reconcile_booking_migration_checksum.sql', $repairRoot . '/sqlite/20260804_000131_reconcile_booking_migration_checksum.sql');

    $repairPdo = new PDO('sqlite::memory:');
    $repairPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $repairPdo->exec('CREATE TABLE schema_migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, migration TEXT NOT NULL UNIQUE, applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, checksum TEXT NULL, status TEXT NOT NULL DEFAULT \'applied\', error_message TEXT NULL, last_attempted_at TEXT NULL)');
    $insertApplied = $repairPdo->prepare('INSERT INTO schema_migrations (migration, checksum, status) VALUES (?, ?, \'applied\')');
    $insertApplied->execute(['20260601_000085_grant_booking_to_usuarios.sql', 'f4fd246413968f3c4d3fff1d75da0d44fe6c6a01b19fc2e72e00bf6c55bc9a42']);
    MigrationRunner::applyPending($repairPdo, 'sqlite', $repairRoot);
    $repairedChecksum = (string) $repairPdo->query("SELECT checksum FROM schema_migrations WHERE migration = '20260601_000085_grant_booking_to_usuarios.sql'")->fetchColumn();
    if ($repairedChecksum !== $currentChecksum) {
        throw new RuntimeException('La reparación debe actualizar solo el checksum histórico conocido al checksum actual.');
    }

    unlink($repairRoot . '/sqlite/20260804_000131_reconcile_booking_migration_checksum.sql');
    rmdir($repairRoot . '/sqlite');
    rmdir($repairRoot);
}

echo "migration_checksum_contract_test: OK\n";
