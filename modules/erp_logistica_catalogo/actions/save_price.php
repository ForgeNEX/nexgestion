<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_catalogo_action_bootstrap(__FILE__, ['erp_log_cat_precios.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_catalog_ensure_schema($pdo);

$productId = (int) ($_POST['product_id'] ?? 0);
$priceName = trim((string) ($_POST['price_name'] ?? ''));
$amount = (float) ($_POST['amount'] ?? 0);
$currencyCode = trim((string) ($_POST['currency_code'] ?? 'EUR'));
$minQuantity = (int) ($_POST['min_quantity'] ?? 1);
$isActive = isset($_POST['is_active']) && (string) $_POST['is_active'] === '1';

if ($productId <= 0 || $priceName === '') {
    return ['ok' => false, 'error' => 'Producto y nombre de tarifa son obligatorios.'];
}

try {
    erp_catalog_insert_price($pdo, $productId, $priceName, $amount, $currencyCode, $minQuantity, $isActive);
    return ['ok' => true, 'message' => 'Tarifa creada correctamente.'];
} catch (Throwable $e) {
    error_log('ERP catalog save_price: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo crear la tarifa.'];
}
