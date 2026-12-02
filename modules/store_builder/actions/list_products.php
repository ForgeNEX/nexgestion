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
        SELECT id, name, slug, sku, price, image_url, short_description, long_description, status, is_featured, sort_order, seo_title, seo_description
        FROM mod_store_builder_products
        ORDER BY sort_order ASC, id DESC
    ");
    $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    if ($rows !== []) {
        $ids = array_map(static fn(array $r): int => (int) ($r['id'] ?? 0), $rows);
        $ids = array_values(array_filter($ids, static fn(int $v): bool => $v > 0));
        if ($ids !== []) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $q = $pdo->prepare("
                SELECT pc.product_id, c.id AS category_id, c.name, c.slug, c.parent_id
                FROM mod_store_builder_product_categories pc
                INNER JOIN mod_store_builder_categories c ON c.id = pc.category_id
                WHERE pc.product_id IN ($marks)
                ORDER BY c.sort_order ASC, c.id ASC
            ");
            $q->execute($ids);
            $rels = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $byProduct = [];
            foreach ($rels as $rel) {
                $pid = (int) ($rel['product_id'] ?? 0);
                if (!isset($byProduct[$pid])) $byProduct[$pid] = [];
                $byProduct[$pid][] = [
                    'id' => (int) ($rel['category_id'] ?? 0),
                    'name' => (string) ($rel['name'] ?? ''),
                    'slug' => (string) ($rel['slug'] ?? ''),
                    'parent_id' => (int) ($rel['parent_id'] ?? 0),
                ];
            }
            foreach ($rows as &$row) {
                $pid = (int) ($row['id'] ?? 0);
                $cats = $byProduct[$pid] ?? [];
                $row['categories'] = $cats;
                $row['category_ids'] = array_map(static fn(array $c): int => (int) ($c['id'] ?? 0), $cats);
                $row['is_featured'] = (int) ($row['is_featured'] ?? 0);
                $row['sort_order'] = (int) ($row['sort_order'] ?? 0);
            }
            unset($row);
        }
    }
    return ['ok' => true, 'products' => $rows];
} catch (Throwable $e) {
    error_log('store_builder list_products: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cargar el catálogo.'];
}
