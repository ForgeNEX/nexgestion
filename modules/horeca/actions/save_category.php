<?php
require_once __DIR__ . '/_guard.php';
$guard = horeca_action_bootstrap(__FILE__, ['horeca_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/schema.php';

horeca_ensure_schema($pdo);

$menuId = (int) ($_POST['menu_id'] ?? 0);
$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$sortOrder = (int) ($_POST['sort_order'] ?? 100);
$isActive = isset($_POST['is_active']) ? 1 : 0;

if ($menuId <= 0 || $name === '') {
    return ['ok' => false, 'error' => 'Completa carta y nombre de categoría.'];
}

try {
    if ($id > 0) {
        $update = $pdo->prepare('UPDATE mod_horeca_categories SET menu_id = ?, name = ?, sort_order = ?, is_active = ? WHERE id = ?');
        $update->execute([$menuId, $name, $sortOrder, $isActive, $id]);
    } else {
        $insert = $pdo->prepare('INSERT INTO mod_horeca_categories (menu_id, name, sort_order, is_active) VALUES (?, ?, ?, ?)');
        $insert->execute([$menuId, $name, $sortOrder, $isActive]);
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error save_category horeca: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar la categoría.'];
}
