<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Billing/Verifactu/FiscalIdentityValidator.php';

use App\Billing\Verifactu\FiscalIdentityValidator;

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

expect(FiscalIdentityValidator::isValidSpanishIdentifier('12345678Z'), 'El DNI de control válido debe aceptarse.');
expect(!FiscalIdentityValidator::isValidSpanishIdentifier('12345678A'), 'Un DNI con letra falsa debe rechazarse.');
expect(FiscalIdentityValidator::isValidSpanishIdentifier('B12345674'), 'El CIF de control válido debe aceptarse.');
expect(!FiscalIdentityValidator::isValidSpanishIdentifier('B12345675'), 'Un CIF con control falso debe rechazarse.');

$autonomo = [
    'taxpayer_name' => 'Ana Prueba',
    'taxpayer_business_type' => 'autonomo',
    'taxpayer_nif' => '12345678Z',
    'taxpayer_address' => 'Calle Mayor 1',
    'taxpayer_postal_code' => '28001',
    'taxpayer_city' => 'Madrid',
    'taxpayer_province' => 'Madrid',
    'taxpayer_country' => 'España',
];
FiscalIdentityValidator::assertIssuerConfiguration($autonomo);

$invalidType = $autonomo;
$invalidType['taxpayer_business_type'] = 'sociedad_limitada';
try {
    FiscalIdentityValidator::assertIssuerConfiguration($invalidType);
    throw new RuntimeException('Una SL no puede usar un DNI como identificador fiscal.');
} catch (RuntimeException $e) {
    expect($e->getMessage() !== 'Una SL no puede usar un DNI como identificador fiscal.', $e->getMessage());
}

echo "OK: identidad fiscal española y forma jurídica verificadas.\n";
