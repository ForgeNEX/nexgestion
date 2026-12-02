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
$parentId = (int) ($_POST['parent_id'] ?? 0);
$description = trim((string) ($_POST['description'] ?? ''));
$imageUrl = trim((string) ($_POST['image_url'] ?? ''));
$status = strtolower(trim((string) ($_POST['status'] ?? 'active')));
$status = in_array($status, ['active', 'draft', 'archived'], true) ? $status : 'active';
$isFeatured = (int) ($_POST['is_featured'] ?? 0) === 1 ? 1 : 0;
$sortOrder = (int) ($_POST['sort_order'] ?? 0);
$seoTitle = trim((string) ($_POST['seo_title'] ?? ''));
$seoDescription = trim((string) ($_POST['seo_description'] ?? ''));
$userId = isset($current_user_id) ? (int) $current_user_id : null;

if ($name === '') {
    return ['ok' => false, 'error' => 'Nombre obligatorio.'];
}

$slug = $slugRaw !== '' ? $slugRaw : $name;
$slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9\-]+/', '-', $slug), '-'));
if ($slug === '') {
    return ['ok' => false, 'error' => 'Slug inválido.'];
}

if ($id > 0 && $parentId === $id) {
    return ['ok' => false, 'error' => 'Una categoría no puede ser su propio padre.'];
}

try {
    if ($id > 0 && $parentId > 0) {
        $seen = [$id => true];
        $cursor = $parentId;
        for ($i = 0; $i < 40 && $cursor > 0; $i++) {
            if (isset($seen[$cursor])) {
                return ['ok' => false, 'error' => 'Jerarquía inválida: ciclo detectado.'];
            }
            $seen[$cursor] = true;
            $q = $pdo->prepare('SELECT parent_id FROM mod_store_builder_categories WHERE id = :id');
            $q->execute([':id' => $cursor]);
            $next = $q->fetchColumn();
            $cursor = $next !== false ? (int) $next : 0;
        }
    }

    if ($id > 0) {
        $stmt = $pdo->prepare("
            UPDATE mod_store_builder_categories
            SET parent_id = :parent_id,
                slug = :slug,
                name = :name,
                description = :description,
                image_url = :image_url,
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
            ':parent_id' => $parentId > 0 ? $parentId : null,
            ':slug' => $slug,
            ':name' => $name,
            ':description' => $description !== '' ? $description : null,
            ':image_url' => $imageUrl !== '' ? $imageUrl : null,
            ':status' => $status,
            ':is_featured' => $isFeatured,
            ':sort_order' => $sortOrder,
            ':seo_title' => $seoTitle !== '' ? $seoTitle : null,
            ':seo_description' => $seoDescription !== '' ? $seoDescription : null,
            ':updated_by_user_id' => $userId,
        ]);
        return ['ok' => true, 'message' => 'Categoría actualizada.'];
    }

    $stmt = $pdo->prepare("
        INSERT INTO mod_store_builder_categories
        (parent_id, slug, name, description, image_url, status, is_featured, sort_order, seo_title, seo_description, created_by_user_id, updated_by_user_id, created_at, updated_at)
        VALUES
        (:parent_id, :slug, :name, :description, :image_url, :status, :is_featured, :sort_order, :seo_title, :seo_description, :created_by_user_id, :updated_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ");
    $stmt->execute([
        ':parent_id' => $parentId > 0 ? $parentId : null,
        ':slug' => $slug,
        ':name' => $name,
        ':description' => $description !== '' ? $description : null,
        ':image_url' => $imageUrl !== '' ? $imageUrl : null,
        ':status' => $status,
        ':is_featured' => $isFeatured,
        ':sort_order' => $sortOrder,
        ':seo_title' => $seoTitle !== '' ? $seoTitle : null,
        ':seo_description' => $seoDescription !== '' ? $seoDescription : null,
        ':created_by_user_id' => $userId,
        ':updated_by_user_id' => $userId,
    ]);
    return ['ok' => true, 'message' => 'Categoría creada.', 'id' => (int) $pdo->lastInsertId()];
} catch (Throwable $e) {
    error_log('store_builder save_category: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la categoría.'];
}
