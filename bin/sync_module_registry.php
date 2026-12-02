#!/usr/bin/env php
<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/src/Marketplace/TenantModuleEntitlementSynchronizer.php';
require_once dirname(__DIR__) . '/src/Modulos/GestorModulos.php';

use App\Marketplace\TenantModuleEntitlementSynchronizer;
use App\Modulos\GestorModulos;

try {
    $requested = array_filter(array_map('trim', explode(',', (string) app_env('MODULES_ALLOWED', ''))), static fn (string $slug): bool => $slug !== '');
    (new TenantModuleEntitlementSynchronizer($pdo, dirname(__DIR__)))->synchronize($requested);
    $manager = new GestorModulos($pdo, dirname(__DIR__));
    $manager->sincronizar(true);
    fwrite(STDOUT, "[sync_module_registry] OK: módulos, alias públicos y dispatchers sincronizados.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[sync_module_registry] ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
