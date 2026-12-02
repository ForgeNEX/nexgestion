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
$name = trim((string) ($_POST['name'] ?? ''));
$slugRaw = trim((string) ($_POST['slug'] ?? ''));
if ($name === '') {
    return ['ok' => false, 'error' => 'Debes indicar nombre de carta.'];
}
$slug = horeca_slugify($slugRaw !== '' ? $slugRaw : $name);

try {
    $exists = $pdo->prepare('SELECT id FROM mod_horeca_menus WHERE slug = ? LIMIT 1');
    $exists->execute([$slug]);
    if ((int) ($exists->fetchColumn() ?: 0) > 0) {
        $slug .= '-' . substr((string) time(), -4);
    }

    $ins = $pdo->prepare('INSERT INTO mod_horeca_menus (name, slug, tax_rate, accent_color, show_prices_with_tax, is_active) VALUES (?, ?, 21.00, ?, 1, 1)');
    $ins->execute([$name, $slug, '#8c6b4a']);
    $newMenuId = (int) ($pdo->lastInsertId() ?: 0);
    if ($newMenuId > 0) {
        $seed = $pdo->prepare('INSERT INTO mod_horeca_categories (menu_id, name, sort_order, is_active) VALUES (?, ?, ?, 1)');
        $seed->execute([$newMenuId, 'Entrantes', 10]);
        $seed->execute([$newMenuId, 'Platos principales', 20]);
        $seed->execute([$newMenuId, 'Bebidas', 30]);
    }

    return ['ok' => true, 'message' => 'Carta creada.'];
} catch (Throwable $e) {
    error_log('Error save_menu horeca: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la carta.'];
}
