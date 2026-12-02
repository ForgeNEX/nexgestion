<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_catalog.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);

$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$slugRaw = trim((string) ($_POST['slug'] ?? ''));
$sku = trim((string) ($_POST['sku'] ?? ''));
$price = (float) ($_POST['price'] ?? 0);
$imageUrl = trim((string) ($_POST['image_url'] ?? ''));
$shortDescription = trim((string) ($_POST['short_description'] ?? ''));
$longDescription = trim((string) ($_POST['long_description'] ?? ''));
$status = strtolower(trim((string) ($_POST['status'] ?? 'active')));
$status = in_array($status, ['active', 'draft', 'archived'], true) ? $status : 'active';
$isFeatured = (int) ($_POST['is_featured'] ?? 0) === 1 ? 1 : 0;
$sortOrder = (int) ($_POST['sort_order'] ?? 0);
$seoTitle = trim((string) ($_POST['seo_title'] ?? ''));
$seoDescription = trim((string) ($_POST['seo_description'] ?? ''));
$categoryIdsRaw = $_POST['category_ids'] ?? [];
$categoryIds = [];
if (is_array($categoryIdsRaw)) {
    foreach ($categoryIdsRaw as $cid) {
        $v = (int) $cid;
        if ($v > 0) $categoryIds[] = $v;
    }
} else {
    $parts = array_filter(array_map('trim', explode(',', (string) $categoryIdsRaw)));
    foreach ($parts as $cid) {
        $v = (int) $cid;
        if ($v > 0) $categoryIds[] = $v;
    }
}
$categoryIds = array_values(array_unique($categoryIds));
$userId = isset($current_user_id) ? (int) $current_user_id : null;

if ($name === '') {
    return ['ok' => false, 'error' => 'Nombre obligatorio.'];
}

$slug = $slugRaw !== '' ? $slugRaw : $name;
$slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9\-]+/', '-', $slug), '-'));
if ($slug === '') {
    return ['ok' => false, 'error' => 'Slug inválido.'];
}
if ($price < 0) {
    $price = 0;
}

try {
    $slugQuery = $pdo->prepare('SELECT id FROM mod_store_builder_products WHERE slug = :slug LIMIT 1');
    $slugQuery->execute([':slug' => $slug]);
    $slugOwner = (int) ($slugQuery->fetchColumn() ?: 0);
    if ($slugOwner > 0 && $slugOwner !== $id) {
        return ['ok' => false, 'error' => 'Ese slug ya está en uso por otro producto.'];
    }

    if ($id > 0) {
        $stmt = $pdo->prepare("
            UPDATE mod_store_builder_products
            SET name = :name,
                slug = :slug,
                sku = :sku,
                price = :price,
                image_url = :image_url,
                short_description = :short_description,
                long_description = :long_description,
                status = :status,
                is_featured = :is_featured,
                sort_order = :sort_order,
                seo_title = :seo_title,
                seo_description = :seo_description,
                updated_by_user_id = :updated_by_user_id,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id' => $id,
            ':name' => $name,
            ':slug' => $slug,
            ':sku' => $sku !== '' ? $sku : null,
            ':price' => $price,
            ':image_url' => $imageUrl !== '' ? $imageUrl : null,
            ':short_description' => $shortDescription !== '' ? $shortDescription : null,
            ':long_description' => $longDescription !== '' ? $longDescription : null,
            ':status' => $status,
            ':is_featured' => $isFeatured,
            ':sort_order' => $sortOrder,
            ':seo_title' => $seoTitle !== '' ? $seoTitle : null,
            ':seo_description' => $seoDescription !== '' ? $seoDescription : null,
            ':updated_by_user_id' => $userId,
        ]);
        $pdo->prepare('DELETE FROM mod_store_builder_product_categories WHERE product_id = :product_id')->execute([':product_id' => $id]);
        if ($categoryIds !== []) {
            $ins = $pdo->prepare('INSERT INTO mod_store_builder_product_categories (product_id, category_id, created_at) VALUES (:product_id, :category_id, CURRENT_TIMESTAMP)');
            foreach ($categoryIds as $cid) {
                $ins->execute([':product_id' => $id, ':category_id' => $cid]);
            }
        }
        return ['ok' => true, 'message' => 'Producto actualizado.'];
    }

    $stmt = $pdo->prepare("
        INSERT INTO mod_store_builder_products
        (name, slug, sku, price, image_url, short_description, long_description, status, is_featured, sort_order, seo_title, seo_description, created_by_user_id, updated_by_user_id, created_at, updated_at)
        VALUES
        (:name, :slug, :sku, :price, :image_url, :short_description, :long_description, :status, :is_featured, :sort_order, :seo_title, :seo_description, :created_by_user_id, :updated_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ");
    $stmt->execute([
        ':name' => $name,
        ':slug' => $slug,
        ':sku' => $sku !== '' ? $sku : null,
        ':price' => $price,
        ':image_url' => $imageUrl !== '' ? $imageUrl : null,
        ':short_description' => $shortDescription !== '' ? $shortDescription : null,
        ':long_description' => $longDescription !== '' ? $longDescription : null,
        ':status' => $status,
        ':is_featured' => $isFeatured,
        ':sort_order' => $sortOrder,
        ':seo_title' => $seoTitle !== '' ? $seoTitle : null,
        ':seo_description' => $seoDescription !== '' ? $seoDescription : null,
        ':created_by_user_id' => $userId,
        ':updated_by_user_id' => $userId,
    ]);
    $newId = (int) $pdo->lastInsertId();
    if ($categoryIds !== []) {
        $ins = $pdo->prepare('INSERT INTO mod_store_builder_product_categories (product_id, category_id, created_at) VALUES (:product_id, :category_id, CURRENT_TIMESTAMP)');
        foreach ($categoryIds as $cid) {
            $ins->execute([':product_id' => $newId, ':category_id' => $cid]);
        }
    }
    return ['ok' => true, 'message' => 'Producto creado.', 'id' => $newId];
} catch (Throwable $e) {
    error_log('store_builder save_product: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el producto.'];
}
