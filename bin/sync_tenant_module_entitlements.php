#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/src/Marketplace/TenantModuleEntitlementSynchronizer.php';

use App\Marketplace\TenantModuleEntitlementSynchronizer;

try {
    $options = getopt('', ['modules:']);
    $rawModules = is_string($options['modules'] ?? null)
        ? $options['modules']
        : (string) app_env('MODULES_ALLOWED', '');
    $requested = array_filter(array_map('trim', explode(',', $rawModules)), static fn (string $slug): bool => $slug !== '');

    $active = (new TenantModuleEntitlementSynchronizer($pdo, dirname(__DIR__)))->synchronize($requested);
    fwrite(STDOUT, '[sync_tenant_module_entitlements] OK: ' . implode(',', $active) . "\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '[sync_tenant_module_entitlements] ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
