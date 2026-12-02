<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_catalogo_action_bootstrap(__FILE__, ['erp_log_cat_productos.gestionar'], ['POST']);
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
$categoryName = trim((string) ($_POST['category_name'] ?? ''));
$brandName = trim((string) ($_POST['brand_name'] ?? ''));
$productType = trim((string) ($_POST['product_type'] ?? 'simple'));
$rawStockPolicy = $_POST['is_stock_managed'] ?? '1';
$rawBaseUnitId = $_POST['base_unit_id'] ?? 1;
$priceCost = (float) ($_POST['price_cost'] ?? 0);
$priceSale = (float) ($_POST['price_sale'] ?? 0);

if ($sku === '' || $name === '') {
    return ['ok' => false, 'error' => 'SKU y nombre son obligatorios.'];
}
if (!is_scalar($rawStockPolicy) || !in_array((string) $rawStockPolicy, ['0', '1'], true)) {
    return ['ok' => false, 'error' => 'La política de inventario no es válida.'];
}
$isStockManaged = (int) $rawStockPolicy;
if (!is_scalar($rawBaseUnitId) || filter_var((string) $rawBaseUnitId, FILTER_VALIDATE_INT) === false || (int) $rawBaseUnitId <= 0) {
    return ['ok' => false, 'error' => 'La unidad base no es válida.'];
}
$baseUnitId = (int) $rawBaseUnitId;

try {
    $typeLabels = erp_catalog_type_labels($pdo);
    if (!array_key_exists($productType, $typeLabels)) {
        $productType = array_key_first($typeLabels) ?: 'simple';
    }
    $unitStmt = $pdo->prepare('SELECT id FROM erp_units_of_measure WHERE id = ? AND is_active = 1 LIMIT 1');
    $unitStmt->execute([$baseUnitId]);
    if ($unitStmt->fetchColumn() === false) {
        return ['ok' => false, 'error' => 'La unidad base seleccionada no existe o está inactiva.'];
    }
    $categoryId = erp_catalog_find_or_create_term($pdo, 'erp_product_categories', $categoryName);
    $brandId = erp_catalog_find_or_create_term($pdo, 'erp_product_brands', $brandName);
    $slug = erp_catalog_generate_unique_product_slug($pdo, $name);

    $stmt = $pdo->prepare("
        INSERT INTO erp_products (sku, name, slug, description, product_type, is_stock_managed, base_unit_id, category_id, brand_id, price_cost, price_sale)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $sku,
        $name,
        $slug,
        $description !== '' ? $description : null,
        $productType,
        $isStockManaged,
        $baseUnitId,
        $categoryId,
        $brandId,
        $priceCost,
        $priceSale,
    ]);

    return ['ok' => true, 'message' => 'Producto creado correctamente.'];
} catch (Throwable $e) {
    error_log('ERP catalog save_product: ' . $e->getMessage());
    if (stripos($e->getMessage(), 'unique') !== false || stripos($e->getMessage(), 'duplicate') !== false) {
        return ['ok' => false, 'error' => 'El SKU ya existe en catálogo.'];
    }
    return ['ok' => false, 'error' => 'No se pudo guardar el producto.'];
}
