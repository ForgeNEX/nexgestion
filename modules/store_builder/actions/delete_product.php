<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_catalog.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Producto inválido.'];
}

try {
    $pdo->prepare('DELETE FROM mod_store_builder_product_categories WHERE product_id = :id')->execute([':id' => $id]);
    $stmt = $pdo->prepare('DELETE FROM mod_store_builder_products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return ['ok' => true, 'message' => 'Producto eliminado.'];
} catch (Throwable $e) {
    error_log('store_builder delete_product: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el producto.'];
}
