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
$categoryId = (int) ($_POST['category_id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$price = (float) ($_POST['price'] ?? 0.00);
$sortOrder = (int) ($_POST['sort_order'] ?? 100);
$isActive = isset($_POST['is_active']) ? 1 : 0;
$isSoldOut = isset($_POST['is_sold_out']) ? 1 : 0;
$allergensRaw = $_POST['allergens'] ?? [];
$allergensStr = is_array($allergensRaw) ? implode(',', array_map('trim', $allergensRaw)) : '';

if ($menuId <= 0 || $categoryId <= 0 || $name === '') {
    return ['ok' => false, 'error' => 'El nombre y la categoría son obligatorios.'];
}

try {
    $checkCat = $pdo->prepare('SELECT id FROM mod_horeca_categories WHERE id = ? AND menu_id = ? LIMIT 1');
    $checkCat->execute([$categoryId, $menuId]);
    if (!$checkCat->fetchColumn()) {
        return ['ok' => false, 'error' => 'La categoría no pertenece a la carta seleccionada.'];
    }

    $imagePath = null;
    $uploadDir = app_module_upload_dir('horeca', 'images') . '/';

    if (isset($_FILES['image']) && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
        $fileName = (string) ($_FILES['image']['name'] ?? '');
        $tmpName = (string) ($_FILES['image']['tmp_name'] ?? '');
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if (in_array($ext, $allowedExts, true)) {
            $newFileName = 'item_' . time() . '_' . substr(md5(uniqid('', true)), 0, 8) . '.' . $ext;
            if (move_uploaded_file($tmpName, $uploadDir . $newFileName)) {
                $imagePath = app_module_upload_relative_dir('horeca', 'images') . '/' . $newFileName;
            }
        }
    }

    if ($id > 0) {
        if ($imagePath === null) {
            $stmtOld = $pdo->prepare('SELECT image_path FROM mod_horeca_items WHERE id = ? LIMIT 1');
            $stmtOld->execute([$id]);
            $imagePath = (string) ($stmtOld->fetchColumn() ?: '');
        } else {
            $stmtOld = $pdo->prepare('SELECT image_path FROM mod_horeca_items WHERE id = ? LIMIT 1');
            $stmtOld->execute([$id]);
            $oldPath = (string) ($stmtOld->fetchColumn() ?: '');
            if ($oldPath !== '' && file_exists(__DIR__ . '/../../../' . $oldPath)) {
                @unlink(__DIR__ . '/../../../' . $oldPath);
            }
        }

        $update = $pdo->prepare('UPDATE mod_horeca_items SET menu_id=?, category_id=?, name=?, description=?, price=?, allergens=?, image_path=?, is_active=?, is_sold_out=?, sort_order=? WHERE id=?');
        $update->execute([$menuId, $categoryId, $name, $description, $price, $allergensStr, $imagePath, $isActive, $isSoldOut, $sortOrder, $id]);
    } else {
        $insert = $pdo->prepare('INSERT INTO mod_horeca_items (menu_id, category_id, name, description, price, allergens, image_path, is_active, is_sold_out, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $insert->execute([$menuId, $categoryId, $name, $description, $price, $allergensStr, $imagePath, $isActive, $isSoldOut, $sortOrder]);
    }

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error save_item horeca: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar el plato/producto.'];
}
