<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_catalog.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);

try {
    $stmt = $pdo->query("
        SELECT id, parent_id, slug, name, description, image_url, status, is_featured, sort_order, seo_title, seo_description
        FROM mod_store_builder_categories
        ORDER BY sort_order ASC, id ASC
    ");
    $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($rows as &$row) {
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['parent_id'] = (int) ($row['parent_id'] ?? 0);
        $row['is_featured'] = (int) ($row['is_featured'] ?? 0);
        $row['sort_order'] = (int) ($row['sort_order'] ?? 0);
    }
    unset($row);
    return ['ok' => true, 'categories' => $rows];
} catch (Throwable $e) {
    error_log('store_builder list_categories: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron cargar las categorías.'];
}
