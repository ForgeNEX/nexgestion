<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Billing\Verifactu\VerifactuService;

if (!extension_loaded('openssl') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "SKIP: OpenSSL o PDO SQLite no disponible.\n");
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
$service = new VerifactuService($pdo);

$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
if ($key === false) {
    throw new RuntimeException('No se pudo generar una clave temporal para la prueba.');
}
$certificate = openssl_csr_sign(
    openssl_csr_new(['commonName' => 'Tenant de prueba', 'organizationName' => 'NEXGestion Test'], $key),
    null,
    $key,
    2
);
if ($certificate === false) {
    throw new RuntimeException('No se pudo generar el certificado temporal.');
}
$path = tempnam(sys_get_temp_dir(), 'vf-cert-');
if ($path === false || !openssl_pkcs12_export_to_file($certificate, $path, $key, 'secreta')) {
    throw new RuntimeException('No se pudo exportar el certificado temporal.');
}

try {
    $valid = $service->validateCertificate(['certificate_path' => $path, 'certificate_password' => 'secreta']);
    if (($valid['valid'] ?? false) !== true || ($valid['subject'] ?? '') === '') {
        throw new RuntimeException('Un P12 válido debía superar la validación local.');
    }
    $invalid = $service->validateCertificate(['certificate_path' => $path, 'certificate_password' => 'incorrecta']);
    if (($invalid['valid'] ?? true) !== false || !str_contains((string) ($invalid['errors'][0] ?? ''), 'No se pudo abrir')) {
        throw new RuntimeException('Una contraseña incorrecta debía bloquear la validación.');
    }
} finally {
    @unlink($path);
}

fwrite(STDOUT, "OK: validación local de certificado VERI*FACTU.\n");
