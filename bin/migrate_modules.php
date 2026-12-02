#!/usr/bin/env php
<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/src/Modulos/GestorModulos.php';

use App\Modulos\GestorModulos;

try {
    $manager = new GestorModulos($pdo, dirname(__DIR__));
    $result = $manager->actualizarModulosInstalados();

    if (!is_array($result) || (($result['ok'] ?? false) !== true)) {
        $error = is_array($result) ? (string) ($result['error'] ?? 'Error desconocido ejecutando migraciones de módulos.') : 'Error desconocido ejecutando migraciones de módulos.';
        fwrite(STDERR, "[migrate_modules] ERROR: {$error}\n");
        exit(2);
    }

    $message = (string) ($result['message'] ?? 'Migraciones de módulos ejecutadas.');
    fwrite(STDOUT, "[migrate_modules] OK: {$message}\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[migrate_modules] EXCEPTION: " . $e->getMessage() . "\n");
    exit(3);
}

