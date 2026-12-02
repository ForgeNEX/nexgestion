<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Marketplace/TenantModuleEntitlementStore.php';
require_once dirname(__DIR__) . '/src/Modulos/GestorModulos.php';

use App\Marketplace\TenantModuleEntitlementStore;
use App\Modulos\GestorModulos;

if (!function_exists('app_env')) {
    function app_env(string $key, mixed $default = null): mixed
    {
        return $default;
    }
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "SKIP: PDO SQLite no disponible.\n");
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$store = new TenantModuleEntitlementStore($pdo);

$first = $store->synchronizeSnapshot(['calendar', 'contracts', 'contracts'], 'test');
$assert($first === ['calendar', 'contracts'], 'El snapshot normaliza y elimina duplicados.');
$assert(array_keys($store->activeSlugs()) === ['calendar', 'contracts'], 'Los derechos activos se leen desde la tabla local.');

$second = $store->synchronizeSnapshot(['contracts'], 'test');
$assert($second === ['contracts'], 'La reconciliación conserva el snapshot solicitado.');
$assert($store->isActive('contracts'), 'El módulo vigente permanece activo.');
$assert(!$store->isActive('calendar'), 'Un módulo retirado deja de estar disponible.');
$status = $pdo->query("SELECT status FROM tenant_owned_modules WHERE module_slug = 'calendar'")->fetchColumn();
$assert($status === 'inactive', 'La retirada conserva trazabilidad local sin borrar la fila.');

$synchronizerSource = (string) file_get_contents(dirname(__DIR__) . '/src/Marketplace/TenantModuleEntitlementSynchronizer.php');
$assert(str_contains($synchronizerSource, "synchronizeSnapshot(\$previous, 'rollback')"), 'Un fallo debe restaurar el snapshot anterior.');
$assert(str_contains($synchronizerSource, 'installed = :installed, enabled = :enabled'), 'Un fallo debe restaurar el lifecycle previo.');

$uninstallAction = (string) file_get_contents(dirname(__DIR__) . '/actions/modulos/uninstall.php');
$modulesView = (string) file_get_contents(dirname(__DIR__) . '/views/modulos.php');
$managerSource = (string) file_get_contents(dirname(__DIR__) . '/src/Modulos/GestorModulos.php');
$assert(str_contains($uninstallAction, 'tieneDerechoComercialModulo'), 'La purga sigue verificando que el manifiesto sea instalable por el tenant.');
$assert(!str_contains($managerSource, 'TenantModuleEntitlementStore'), 'El gestor no depende de entitlements externos para instalar un módulo publicado.');
$assert(!str_contains($managerSource, 'Solicítalo desde el panel de control'), 'No se presenta un panel de control retirado como vía de autorización.');
$assert(str_contains($managerSource, 'return true;'), 'Un manifiesto externo publicado queda autorizado para el tenant.');
$assert(str_contains($modulesView, 'Reinstalar y activar'), 'La reinstalación conserva el lifecycle existente.');

$manager = new GestorModulos($pdo, dirname(__DIR__));
$publicationGate = new ReflectionMethod($manager, 'validarPlanComercial');
$publicationGate->setAccessible(true);
$assert(
    $publicationGate->invoke($manager, ['gestion_taller'], ['gestion_taller' => ['source' => 'externo']]) === null,
    'Un módulo publicado queda autorizado sin entitlement remoto.'
);

fwrite(STDOUT, "OK tenant module entitlements contract\n");
