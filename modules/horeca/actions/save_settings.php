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
if ($menuId <= 0) {
    return ['ok' => false, 'error' => 'Carta no válida.'];
}

$restaurantName = trim((string) ($_POST['restaurant_name'] ?? ''));
$menuName = trim((string) ($_POST['menu_name'] ?? ''));
$slug = horeca_slugify((string) ($_POST['slug'] ?? ''));
$accentColor = trim((string) ($_POST['accent_color'] ?? '#8c6b4a'));
$headerBgImage = trim((string) ($_POST['header_bg_image'] ?? ''));
$headerSvgTheme = strtolower(trim((string) ($_POST['header_svg_theme'] ?? 'food')));
$whatsappPhone = preg_replace('/[^0-9+]/', '', (string) ($_POST['whatsapp_phone'] ?? '')) ?? '';
$showPricesWithTax = isset($_POST['show_prices_with_tax']) ? 1 : 0;
$taxRate = (float) ($_POST['tax_rate'] ?? 21);
if ($taxRate < 0) $taxRate = 0;
if ($taxRate > 99.99) $taxRate = 99.99;
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accentColor)) {
    $accentColor = '#8c6b4a';
}
if (!in_array($headerSvgTheme, ['none', 'food', 'minimal', 'elegant'], true)) {
    $headerSvgTheme = 'food';
}
if ($menuName === '') {
    $menuName = 'Carta';
}
if ($slug === '') {
    $slug = horeca_slugify($menuName);
}

try {
    $exists = $pdo->prepare('SELECT id FROM mod_horeca_menus WHERE slug = ? AND id <> ? LIMIT 1');
    $exists->execute([$slug, $menuId]);
    if ((int) ($exists->fetchColumn() ?: 0) > 0) {
        $slug .= '-' . substr((string) time(), -4);
    }

    $stmt = $pdo->prepare('UPDATE mod_horeca_menus SET name = :mname, slug = :slug, tax_rate = :tax, restaurant_name = :rname, accent_color = :color, header_bg_image = :bg, header_svg_theme = :svg, whatsapp_phone = :wa, show_prices_with_tax = :taxflag WHERE id = :id');
    $stmt->execute([
        ':mname' => $menuName,
        ':slug' => $slug,
        ':tax' => $taxRate,
        ':rname' => $restaurantName,
        ':color' => $accentColor,
        ':bg' => $headerBgImage,
        ':svg' => $headerSvgTheme,
        ':wa' => $whatsappPhone,
        ':taxflag' => $showPricesWithTax,
        ':id' => $menuId,
    ]);

    return ['ok' => true, 'message' => 'Ajustes de carta guardados.'];
} catch (Throwable $e) {
    error_log('save_settings horeca: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar los ajustes.'];
}
