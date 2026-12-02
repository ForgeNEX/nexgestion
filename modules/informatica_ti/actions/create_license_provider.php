<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_licencias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/licenses_inventory.php';

$providerName = trim((string) ($_POST['provider_name'] ?? ''));
$websiteUrl = trim((string) ($_POST['website_url'] ?? ''));
$paymentUrl = trim((string) ($_POST['payment_url'] ?? ''));
$costNotes = trim((string) ($_POST['cost_notes'] ?? ''));

if ($providerName === '') {
    return ['ok' => false, 'error' => 'El nombre del proveedor es obligatorio.'];
}

if ($websiteUrl !== '' && !filter_var($websiteUrl, FILTER_VALIDATE_URL)) {
    return ['ok' => false, 'error' => 'URL web del proveedor invalida.'];
}
if ($paymentUrl !== '' && !filter_var($paymentUrl, FILTER_VALIDATE_URL)) {
    return ['ok' => false, 'error' => 'URL de pago invalida.'];
}

try {
    it_licenses_ensure_schema($pdo);

    $stmt = $pdo->prepare('
        INSERT INTO mod_it_license_providers
        (provider_name, website_url, payment_url, cost_notes, is_active, created_at, updated_at)
        VALUES
        (:provider_name, :website_url, :payment_url, :cost_notes, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
    $stmt->execute([
        ':provider_name' => mb_substr($providerName, 0, 180, 'UTF-8'),
        ':website_url' => $websiteUrl !== '' ? $websiteUrl : null,
        ':payment_url' => $paymentUrl !== '' ? $paymentUrl : null,
        ':cost_notes' => $costNotes !== '' ? mb_substr($costNotes, 0, 2000, 'UTF-8') : null,
    ]);

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error it create_license_provider: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el proveedor.'];
}
