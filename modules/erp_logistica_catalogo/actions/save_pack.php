<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_catalogo_action_bootstrap(__FILE__, ['erp_log_cat_packs.gestionar'], ['POST']);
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

$sku = trim((string) ($_POST['sku'] ?? ''));
$name = trim((string) ($_POST['name'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$categoryName = trim((string) ($_POST['category_name'] ?? ''));
$brandName = trim((string) ($_POST['brand_name'] ?? ''));
$priceCost = (float) ($_POST['price_cost'] ?? 0);
$priceSale = (float) ($_POST['price_sale'] ?? 0);
$componentIds = $_POST['component_product_id'] ?? [];
$quantities = $_POST['quantity'] ?? [];

if ($sku === '' || $name === '') {
    return ['ok' => false, 'error' => 'SKU y nombre del pack son obligatorios.'];
}

$componentRows = [];
if (is_array($componentIds) && is_array($quantities)) {
    $total = max(count($componentIds), count($quantities));
    for ($i = 0; $i < $total; $i++) {
        $componentRows[] = [
            'component_product_id' => (int) ($componentIds[$i] ?? 0),
            'quantity' => (float) ($quantities[$i] ?? 0),
        ];
    }
}

try {
    $categoryId = erp_catalog_find_or_create_term($pdo, 'erp_product_categories', $categoryName);
    $brandId = erp_catalog_find_or_create_term($pdo, 'erp_product_brands', $brandName);

    erp_catalog_insert_pack(
        $pdo,
        $sku,
        $name,
        $description,
        $categoryId,
        $brandId,
        $priceCost,
        $priceSale,
        $notes,
        $componentRows
    );

    return ['ok' => true, 'message' => 'Pack creado correctamente.'];
} catch (Throwable $e) {
    error_log('ERP catalog save_pack: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo guardar el pack.'];
}
