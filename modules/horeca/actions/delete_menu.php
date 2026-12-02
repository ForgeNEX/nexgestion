<?php
require_once __DIR__ . '/_guard.php';
$guard = horeca_action_bootstrap(__FILE__, ['horeca_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/schema.php';

horeca_ensure_schema($pdo);

$id = (int) ($_POST['menu_id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Carta no válida.'];
}

try {
    $countMenus = (int) ($pdo->query('SELECT COUNT(*) FROM mod_horeca_menus')->fetchColumn() ?: 0);
    if ($countMenus <= 1) {
        return ['ok' => false, 'error' => 'Debes conservar al menos una carta.'];
    }

    $pdo->beginTransaction();
    $sel = $pdo->prepare('SELECT image_path FROM mod_horeca_items WHERE menu_id = ?');
    $sel->execute([$id]);
    $paths = $sel->fetchAll(PDO::FETCH_COLUMN) ?: [];

    $pdo->prepare('DELETE FROM mod_horeca_items WHERE menu_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_horeca_categories WHERE menu_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_horeca_menus WHERE id = ?')->execute([$id]);
    $pdo->commit();

    foreach ($paths as $path) {
        $p = (string) $path;
        if ($p !== '' && file_exists(__DIR__ . '/../../../' . $p)) {
            @unlink(__DIR__ . '/../../../' . $p);
        }
    }

    return ['ok' => true, 'message' => 'Carta eliminada.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error delete_menu horeca: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la carta.'];
}
