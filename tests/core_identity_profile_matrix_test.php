<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/CRM/IdentityProfile.php';

use App\CRM\IdentityProfile;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$personDocuments = ['dni', 'nie', 'passport'];
foreach (['persona', 'autonomo'] as $partyType) {
    foreach ($personDocuments as $documentType) {
        $assert(IdentityProfile::isAllowed($partyType, $documentType), ucfirst($partyType) . " admite {$documentType}.");
    }
    $assert(!IdentityProfile::isAllowed($partyType, 'cif'), ucfirst($partyType) . ' rechaza CIF.');
}

$assert(IdentityProfile::isAllowed('empresa', 'cif'), 'Empresa admite CIF.');
foreach ($personDocuments as $documentType) {
    $assert(!IdentityProfile::isAllowed('empresa', $documentType), "Empresa rechaza {$documentType}.");
}

$assert(IdentityProfile::requiresNationality('nie'), 'NIE exige Nacionalidad.');
$assert(!IdentityProfile::requiresNationality('dni') && !IdentityProfile::requiresNationality('passport') && !IdentityProfile::requiresNationality('cif'), 'DNI, Pasaporte y CIF no exigen Nacionalidad.');

$assert(IdentityProfile::isValidIban(''), 'El IBAN vacío es válido porque el campo core es opcional.');
$assert(IdentityProfile::isValidIban('ES91 2100 0418 4502 0005 1332'), 'Un IBAN informado se normaliza y valida estructuralmente.');

foreach (['actions/clients/create.php', 'actions/clients/update.php', 'actions/prospectos/create.php', 'actions/prospectos/update.php'] as $relativePath) {
    $source = (string) file_get_contents(dirname(__DIR__) . '/' . $relativePath);
    $assert(
        str_contains($source, 'IdentityProfile::isAllowed(')
            && str_contains($source, "=== 'empresa' && \$document_type !== 'cif'"),
        $relativePath . ' aplica la matriz también en servidor.'
    );
}

foreach (['actions/clients/create.php', 'actions/clients/update.php'] as $relativePath) {
    $source = (string) file_get_contents(dirname(__DIR__) . '/' . $relativePath);
    $assert(
        str_contains($source, 'IdentityProfile::requiresNationality($document_type)')
            && str_contains($source, 'La nacionalidad es obligatoria cuando el documento es NIE.'),
        $relativePath . ' exige Nacionalidad para NIE también en servidor.'
    );
}

exit($failures > 0 ? 1 : 0);
