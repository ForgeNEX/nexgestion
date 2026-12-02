<?php
require_once __DIR__ . '/_guard.php';
$guard = horeca_action_bootstrap(__FILE__, ['horeca_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/schema.php';

horeca_ensure_schema($pdo);

$id = (int) ($_POST['id'] ?? 0);
$menuId = (int) ($_POST['menu_id'] ?? 0);
if ($id <= 0 || $menuId <= 0) {
    return ['ok' => false, 'error' => 'Producto no válido.'];
}

try {
    $stmt = $pdo->prepare('SELECT image_path FROM mod_horeca_items WHERE id = ? AND menu_id = ? LIMIT 1');
    $stmt->execute([$id, $menuId]);
    $path = (string) ($stmt->fetchColumn() ?: '');

    $delete = $pdo->prepare('DELETE FROM mod_horeca_items WHERE id = ? AND menu_id = ?');
    $delete->execute([$id, $menuId]);

    if ($path !== '' && file_exists(__DIR__ . '/../../../' . $path)) {
        @unlink(__DIR__ . '/../../../' . $path);
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error delete_item horeca: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al eliminar el producto.'];
}
