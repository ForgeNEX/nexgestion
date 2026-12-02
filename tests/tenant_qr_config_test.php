<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Mobile/TenantQrConfig.php';

use App\Mobile\TenantQrConfig;

$payload = TenantQrConfig::fromTenantUrl('https://crm.example.test/subdir/', 'Tenant de prueba');

if ($payload !== [
    'type' => 'nexgestion.tenant-config',
    'version' => 1,
    'tenant_url' => 'https://crm.example.test/subdir',
    'tenant_name' => 'Tenant de prueba',
]) {
    fwrite(STDERR, "Payload QR inesperado.\n");
    exit(1);
}

$encoded = TenantQrConfig::encode($payload);
$decoded = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
if ($decoded !== $payload) {
    fwrite(STDERR, "El payload QR no conserva su contrato al serializarse.\n");
    exit(1);
}

try {
    TenantQrConfig::fromTenantUrl('ftp://crm.example.test');
    fwrite(STDERR, "Se aceptó un esquema QR no permitido.\n");
    exit(1);
} catch (InvalidArgumentException) {
}

echo "tenant_qr_config_test: OK\n";
