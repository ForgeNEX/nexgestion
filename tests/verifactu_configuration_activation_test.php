<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Billing\Verifactu\VerifactuService;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "SKIP: PDO SQLite no disponible.\n");
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
$service = new VerifactuService($pdo);
$previousSifVersion = getenv('VERIFACTU_SIF_VERSION');
putenv('VERIFACTU_SIF_VERSION=1.5.0');

$config = [
    'enabled' => true,
    'environment' => 'test',
    'test_delivery_enabled' => false,
    'software_vendor_nif' => '',
    'taxpayer_name' => 'Empresa de prueba SL',
    'taxpayer_nif' => 'B12345674',
    'taxpayer_business_type' => 'sociedad_limitada',
    'taxpayer_address' => 'Calle de prueba 1',
    'taxpayer_postal_code' => '28001',
    'taxpayer_city' => 'Madrid',
    'taxpayer_province' => 'Madrid',
    'taxpayer_country' => 'España',
];

$service->assertConfigurationCanBeEnabled($config);

foreach ([
    ['environment' => 'test', 'test_delivery_enabled' => true],
    ['environment' => 'production', 'test_delivery_enabled' => false],
] as $requiredIdentity) {
    try {
        $service->assertConfigurationCanBeEnabled(array_merge($config, $requiredIdentity));
        throw new RuntimeException('La remisión a AEAT debe requerir el NIF del productor del SIF.');
    } catch (RuntimeException $e) {
        if (!str_contains($e->getMessage(), 'productor del software')) {
            throw $e;
        }
    }
}

$service->assertConfigurationCanBeEnabled(array_merge($config, [
    'test_delivery_enabled' => true,
    'software_vendor_nif' => 'B12345674',
]));

if (!$service->saveConfig(array_merge($config, ['software_version' => '99.99.99']))) {
    throw new RuntimeException('No se pudo guardar la configuración temporal de versión SIF.');
}
if (($service->getConfig()['software_version'] ?? '') !== '1.5.0') {
    throw new RuntimeException('La versión fiscal debe venir de VERIFACTU_SIF_VERSION y no de releases del CRM.');
}

putenv($previousSifVersion === false ? 'VERIFACTU_SIF_VERSION' : 'VERIFACTU_SIF_VERSION=' . $previousSifVersion);

fwrite(STDOUT, "OK: activación VERI*FACTU diferencia simulación local y remisión AEAT.\n");
