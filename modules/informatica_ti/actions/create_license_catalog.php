<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_licencias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/licenses_inventory.php';

$providerId = (int) ($_POST['provider_id'] ?? 0);
$softwareName = trim((string) ($_POST['software_name'] ?? ''));
$licenseType = trim((string) ($_POST['license_type'] ?? 'suscripcion'));
$billingModel = trim((string) ($_POST['billing_model'] ?? 'vencimiento'));
$termMonths = (int) ($_POST['term_months'] ?? 0);
$costPriceRaw = trim((string) ($_POST['cost_price'] ?? ''));
$salePriceRaw = trim((string) ($_POST['sale_price'] ?? ''));
$paymentUrl = trim((string) ($_POST['payment_url'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

if ($providerId <= 0 || $softwareName === '') {
    return ['ok' => false, 'error' => 'Proveedor y software son obligatorios.'];
}

$allowedBilling = ['compra', 'vencimiento', 'lifetime'];
if (!in_array($billingModel, $allowedBilling, true)) {
    $billingModel = 'vencimiento';
}

if ($billingModel === 'vencimiento' && $termMonths <= 0) {
    $termMonths = 12;
}
if ($billingModel !== 'vencimiento') {
    $termMonths = null;
}

$costPrice = null;
if ($costPriceRaw !== '') {
    $n = str_replace(',', '.', $costPriceRaw);
    if (!is_numeric($n)) {
        return ['ok' => false, 'error' => 'Precio costo invalido.'];
    }
    $costPrice = (float) $n;
}

$salePrice = null;
if ($salePriceRaw !== '') {
    $n = str_replace(',', '.', $salePriceRaw);
    if (!is_numeric($n)) {
        return ['ok' => false, 'error' => 'Precio venta invalido.'];
    }
    $salePrice = (float) $n;
}

if ($paymentUrl !== '' && !filter_var($paymentUrl, FILTER_VALIDATE_URL)) {
    return ['ok' => false, 'error' => 'Link de pago invalido.'];
}

try {
    it_licenses_ensure_schema($pdo);

    $chk = $pdo->prepare('SELECT id FROM mod_it_license_providers WHERE id = :id LIMIT 1');
    $chk->execute([':id' => $providerId]);
    if (!$chk->fetchColumn()) {
        return ['ok' => false, 'error' => 'Proveedor no encontrado.'];
    }

    $stmt = $pdo->prepare('
        INSERT INTO mod_it_license_catalog
        (provider_id, software_name, license_type, billing_model, term_months, cost_price, sale_price, payment_url, notes, is_active, created_at, updated_at)
        VALUES
        (:provider_id, :software_name, :license_type, :billing_model, :term_months, :cost_price, :sale_price, :payment_url, :notes, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
    $stmt->execute([
        ':provider_id' => $providerId,
        ':software_name' => mb_substr($softwareName, 0, 200, 'UTF-8'),
        ':license_type' => mb_substr($licenseType, 0, 80, 'UTF-8'),
        ':billing_model' => $billingModel,
        ':term_months' => $termMonths,
        ':cost_price' => $costPrice,
        ':sale_price' => $salePrice,
        ':payment_url' => $paymentUrl !== '' ? $paymentUrl : null,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 2000, 'UTF-8') : null,
    ]);

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error it create_license_catalog: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la licencia en inventario.'];
}
