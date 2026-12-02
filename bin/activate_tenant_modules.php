#!/usr/bin/env php
<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/src/Modulos/GestorModulos.php';

use App\Modulos\GestorModulos;

try {
    $allowed = [];
    foreach (explode(',', (string) app_env('MODULES_ALLOWED', '')) as $slug) {
        $slug = strtolower(trim($slug));
        if ($slug !== '') {
            $allowed[$slug] = true;
        }
    }

    if ($allowed === []) {
        fwrite(STDOUT, "[activate_tenant_modules] No hay módulos internos autorizados.\n");
        exit(0);
    }

    $manager = new GestorModulos($pdo, dirname(__DIR__));
    foreach (array_keys($allowed) as $slug) {
        $result = $manager->instalarModulo($slug, true);
        if (($result['ok'] ?? false) !== true && !str_contains((string) ($result['error'] ?? ''), 'ya está instalado')) {
            throw new RuntimeException((string) ($result['error'] ?? 'No se pudo instalar ' . $slug));
        }
    }
    fwrite(STDOUT, "[activate_tenant_modules] OK: módulos autorizados instalados.\n");
} catch (Throwable $e) {
    fwrite(STDERR, "[activate_tenant_modules] ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
