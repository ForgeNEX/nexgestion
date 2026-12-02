<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_licencias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/licenses_inventory.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$clientId = (int) ($_POST['client_id'] ?? 0);
$catalogId = (int) ($_POST['catalog_id'] ?? 0);
$quantity = max(1, (int) ($_POST['quantity'] ?? 1));
$purchaseDate = trim((string) ($_POST['purchase_date'] ?? ''));
$startsAt = trim((string) ($_POST['starts_at'] ?? ''));
$expiresAt = trim((string) ($_POST['expires_at'] ?? ''));
$saleUnitPriceRaw = trim((string) ($_POST['sale_unit_price'] ?? ''));
$status = trim((string) ($_POST['status'] ?? 'activa'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$createdBy = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);

if ($clientId <= 0 || $catalogId <= 0) {
    return ['ok' => false, 'error' => 'Cliente y licencia son obligatorios.', 'selected_client_id' => $clientId];
}

$allowedStatus = ['activa', 'vencida', 'cancelada'];
if (!in_array($status, $allowedStatus, true)) {
    $status = 'activa';
}

$today = (new DateTimeImmutable('today'))->format('Y-m-d');
if ($purchaseDate === '') {
    $purchaseDate = $today;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchaseDate)) {
    return ['ok' => false, 'error' => 'Fecha de compra invalida.', 'selected_client_id' => $clientId];
}
if ($startsAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startsAt)) {
    return ['ok' => false, 'error' => 'Fecha de inicio invalida.', 'selected_client_id' => $clientId];
}
if ($expiresAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresAt)) {
    return ['ok' => false, 'error' => 'Fecha de vencimiento invalida.', 'selected_client_id' => $clientId];
}

$saleUnitPrice = null;
if ($saleUnitPriceRaw !== '') {
    $n = str_replace(',', '.', $saleUnitPriceRaw);
    if (!is_numeric($n)) {
        return ['ok' => false, 'error' => 'Precio de venta invalido.', 'selected_client_id' => $clientId];
    }
    $saleUnitPrice = (float) $n;
}

try {
    it_licenses_ensure_schema($pdo);

    $clientChk = $pdo->prepare('SELECT id, name FROM clients WHERE id = :id LIMIT 1');
    $clientChk->execute([':id' => $clientId]);
    $clientRow = $clientChk->fetch(PDO::FETCH_ASSOC);
    if (!$clientRow) {
        return ['ok' => false, 'error' => 'Cliente no encontrado.', 'selected_client_id' => $clientId];
    }

    $catStmt = $pdo->prepare('
        SELECT c.id, c.software_name, c.billing_model, c.term_months, c.cost_price, c.sale_price
        FROM mod_it_license_catalog c
        WHERE c.id = :id AND c.is_active = 1
        LIMIT 1
    ');
    $catStmt->execute([':id' => $catalogId]);
    $cat = $catStmt->fetch(PDO::FETCH_ASSOC);
    if (!$cat) {
        return ['ok' => false, 'error' => 'Licencia de inventario no encontrada.', 'selected_client_id' => $clientId];
    }

    $billingModel = strtolower(trim((string) ($cat['billing_model'] ?? 'vencimiento')));
    $termMonths = (int) ($cat['term_months'] ?? 0);
    $costUnitPrice = isset($cat['cost_price']) ? (float) $cat['cost_price'] : null;
    if ($saleUnitPrice === null && isset($cat['sale_price'])) {
        $saleUnitPrice = (float) $cat['sale_price'];
    }

    if ($startsAt === '') {
        $startsAt = $purchaseDate;
    }

    if ($expiresAt === '') {
        if ($billingModel === 'lifetime') {
            $expiresAt = null;
        } elseif ($billingModel === 'vencimiento' && $termMonths > 0) {
            $expiresAt = it_licenses_add_months($startsAt, $termMonths);
        }
    }

    $totalSale = null;
    if ($saleUnitPrice !== null) {
        $totalSale = $saleUnitPrice * $quantity;
    }

    $stmt = $pdo->prepare('
        INSERT INTO mod_it_client_licenses
        (client_id, catalog_id, quantity, purchase_date, starts_at, expires_at, status, cost_unit_price, sale_unit_price, total_sale_amount, notes, created_by, created_at, updated_at)
        VALUES
        (:client_id, :catalog_id, :quantity, :purchase_date, :starts_at, :expires_at, :status, :cost_unit_price, :sale_unit_price, :total_sale_amount, :notes, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
    $stmt->execute([
        ':client_id' => $clientId,
        ':catalog_id' => $catalogId,
        ':quantity' => $quantity,
        ':purchase_date' => $purchaseDate,
        ':starts_at' => $startsAt !== '' ? $startsAt : null,
        ':expires_at' => $expiresAt,
        ':status' => $status,
        ':cost_unit_price' => $costUnitPrice,
        ':sale_unit_price' => $saleUnitPrice,
        ':total_sale_amount' => $totalSale,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 2000, 'UTF-8') : null,
        ':created_by' => $createdBy > 0 ? $createdBy : null,
    ]);
    $clientLicenseId = (int) $pdo->lastInsertId();

    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
        $gestor_modulos->do_hook('it.license.assigned', [
            'client_license_id' => $clientLicenseId > 0 ? $clientLicenseId : null,
            'client_id' => $clientId,
            'client_name' => (string) ($clientRow['name'] ?? ''),
            'license_name' => (string) ($cat['software_name'] ?? ''),
            'catalog_id' => $catalogId,
            'quantity' => $quantity,
            'purchase_date' => $purchaseDate,
            'starts_at' => $startsAt,
            'expires_at' => $expiresAt,
            'status' => $status,
            'created_by_user_id' => $createdBy > 0 ? $createdBy : null,
        ]);
    }

    return ['ok' => true, 'selected_client_id' => $clientId];
} catch (Throwable $e) {
    error_log('Error it sell_license_to_client: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo asignar la licencia al cliente.', 'selected_client_id' => $clientId];
}
