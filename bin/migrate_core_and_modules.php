#!/usr/bin/env php
<?php
declare(strict_types=1);

// db.php autoejecuta migraciones en CLI por defecto. Este entrypoint es el
// dueño explícito de esa ejecución para evitar que el runner se invoque dos veces.
define('NEXGESTION_MIGRATION_ENTRYPOINT', true);

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/src/Database/MigrationRunner.php';
require_once dirname(__DIR__) . '/src/Modulos/GestorModulos.php';
require_once dirname(__DIR__) . '/src/Fichador/actions/_schema.php';

use App\Database\MigrationRunner;
use App\Modulos\GestorModulos;

try {
    MigrationRunner::applyPending($pdo, DB_DRIVER, dirname(__DIR__) . '/db/migrations');

    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE status = 'failed'");
        $failedCore = (int) ($stmt ? $stmt->fetchColumn() : 0);
    } catch (Throwable $e) {
        $failedCore = 0;
    }
    if ($failedCore > 0) {
        fwrite(STDERR, "[migrate_core_and_modules] ERROR: existen migraciones core fallidas ({$failedCore}).\n");
        exit(2);
    }

    fichador_ensure_schema($pdo);

    $manager = new GestorModulos($pdo, dirname(__DIR__));
    $result = $manager->actualizarModulosInstalados();
    if (!is_array($result) || (($result['ok'] ?? false) !== true)) {
        $error = is_array($result) ? (string) ($result['error'] ?? 'Error desconocido en migraciones de módulos.') : 'Error desconocido en migraciones de módulos.';
        fwrite(STDERR, "[migrate_core_and_modules] ERROR: {$error}\n");
        exit(3);
    }

    $message = (string) ($result['message'] ?? 'Migraciones de módulos ejecutadas.');
    fwrite(STDOUT, "[migrate_core_and_modules] OK: core + módulos aplicados. {$message}\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[migrate_core_and_modules] EXCEPTION: " . $e->getMessage() . "\n");
    exit(4);
}
