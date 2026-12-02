<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_catalog.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);

$defaults = [
    'store_name' => 'NEX Store',
    'store_tagline' => 'Tu tienda online lista para publicar.',
    'hero_title' => 'Diseño premium para tu tienda',
    'hero_text' => 'Publica una tienda rápida con categorías, productos destacados y checkout conectado al CRM.',
    'hero_cta_label' => 'Comprar ahora',
    'hero_cta_link' => '#',
    'seo_title' => 'Tienda online',
    'seo_description' => 'Catálogo online publicado desde Store Builder.',
    'shipping_enabled' => 1,
    'shipping_flat_rate_cents' => 495,
    'shipping_free_over_cents' => 10000,
    'shipping_pickup_enabled' => 1,
    'shipping_pickup_label' => 'Recogida en tienda',
    'shipping_allowed_countries' => ['España'],
    'home_product_ids' => [],
    'home_category_ids' => [],
];

try {
    $stmt = $pdo->prepare('SELECT content_json FROM mod_store_builder_sections WHERE section_key = ? LIMIT 1');
    $stmt->execute(['store_settings']);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row) {
        return ['ok' => true, 'settings' => $defaults];
    }
    $decoded = json_decode((string) ($row['content_json'] ?? ''), true);
    if (!is_array($decoded)) {
        return ['ok' => true, 'settings' => $defaults];
    }
    $decoded['shipping_enabled'] = (int) (($decoded['shipping_enabled'] ?? 1) ? 1 : 0);
    $decoded['shipping_flat_rate_cents'] = max(0, (int) ($decoded['shipping_flat_rate_cents'] ?? 495));
    $decoded['shipping_free_over_cents'] = max(0, (int) ($decoded['shipping_free_over_cents'] ?? 10000));
    $decoded['shipping_pickup_enabled'] = (int) (($decoded['shipping_pickup_enabled'] ?? 1) ? 1 : 0);
    $decoded['shipping_pickup_label'] = trim((string) ($decoded['shipping_pickup_label'] ?? 'Recogida en tienda'));
    $decoded['shipping_allowed_countries'] = array_values(array_filter(array_map(static function ($value): string {
        return trim((string) $value);
    }, (array) ($decoded['shipping_allowed_countries'] ?? ['España'])), static function (string $value): bool {
        return $value !== '';
    }));
    $decoded['home_product_ids'] = array_values(array_filter(array_map('intval', (array) ($decoded['home_product_ids'] ?? [])), static function (int $id): bool {
        return $id > 0;
    }));
    $decoded['home_category_ids'] = array_values(array_filter(array_map('intval', (array) ($decoded['home_category_ids'] ?? [])), static function (int $id): bool {
        return $id > 0;
    }));
    return ['ok' => true, 'settings' => array_merge($defaults, $decoded)];
} catch (Throwable $e) {
    error_log('store_builder list_settings: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron cargar los ajustes.'];
}
