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
    return ['ok' => false, 'error' => 'Categoría no válida.'];
}

try {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM mod_horeca_items WHERE category_id = ? AND menu_id = ?');
    $stmt->execute([$id, $menuId]);
    if ((int) $stmt->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'No puedes eliminar una categoría con platos.'];
    }
    $delete = $pdo->prepare('DELETE FROM mod_horeca_categories WHERE id = ? AND menu_id = ?');
    $delete->execute([$id, $menuId]);
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error delete_category horeca: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al eliminar la categoría.'];
}
