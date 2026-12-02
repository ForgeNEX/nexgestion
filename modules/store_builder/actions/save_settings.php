<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_catalog.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);

$settings = [
    'store_name' => trim((string) ($_POST['store_name'] ?? '')),
    'store_tagline' => trim((string) ($_POST['store_tagline'] ?? '')),
    'hero_title' => trim((string) ($_POST['hero_title'] ?? '')),
    'hero_text' => trim((string) ($_POST['hero_text'] ?? '')),
    'hero_cta_label' => trim((string) ($_POST['hero_cta_label'] ?? '')),
    'hero_cta_link' => trim((string) ($_POST['hero_cta_link'] ?? '')),
    'seo_title' => trim((string) ($_POST['seo_title'] ?? '')),
    'seo_description' => trim((string) ($_POST['seo_description'] ?? '')),
    'shipping_enabled' => (string) ($_POST['shipping_enabled'] ?? '1') === '0' ? 0 : 1,
    'shipping_flat_rate_cents' => max(0, (int) round(((float) ($_POST['shipping_flat_rate'] ?? 4.95)) * 100)),
    'shipping_free_over_cents' => max(0, (int) round(((float) ($_POST['shipping_free_over'] ?? 100)) * 100)),
    'shipping_pickup_enabled' => (string) ($_POST['shipping_pickup_enabled'] ?? '1') === '1' ? 1 : 0,
    'shipping_pickup_label' => trim((string) ($_POST['shipping_pickup_label'] ?? 'Recogida en tienda')),
    'shipping_allowed_countries' => array_values(array_filter(array_map(static function ($value): string {
        return trim((string) $value);
    }, preg_split('/[\r\n,;]+/', (string) ($_POST['shipping_allowed_countries'] ?? 'España')) ?: []), static function (string $value): bool {
        return $value !== '';
    })),
    'home_product_ids' => array_values(array_filter(array_map('intval', is_array($_POST['home_product_ids'] ?? null) ? $_POST['home_product_ids'] : explode(',', (string) ($_POST['home_product_ids'] ?? ''))), static function (int $id): bool {
        return $id > 0;
    })),
    'home_category_ids' => array_values(array_filter(array_map('intval', is_array($_POST['home_category_ids'] ?? null) ? $_POST['home_category_ids'] : explode(',', (string) ($_POST['home_category_ids'] ?? ''))), static function (int $id): bool {
        return $id > 0;
    })),
];

if ($settings['store_name'] === '') {
    $settings['store_name'] = 'NEX Store';
}
if ($settings['shipping_pickup_label'] === '') {
    $settings['shipping_pickup_label'] = 'Recogida en tienda';
}
if ($settings['shipping_allowed_countries'] === []) {
    $settings['shipping_allowed_countries'] = ['España'];
}

$json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json === false) {
    return ['ok' => false, 'error' => 'No se pudieron serializar los ajustes.'];
}

$userId = isset($current_user_id) ? (int) $current_user_id : null;

try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("
            INSERT INTO mod_store_builder_sections (section_key, content_json, created_by_user_id, updated_by_user_id, created_at, updated_at)
            VALUES (:section_key, :content_json, :created_by_user_id, :updated_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(section_key) DO UPDATE SET
                content_json = excluded.content_json,
                updated_by_user_id = excluded.updated_by_user_id,
                updated_at = CURRENT_TIMESTAMP
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO mod_store_builder_sections (section_key, content_json, created_by_user_id, updated_by_user_id, created_at, updated_at)
            VALUES (:section_key, :content_json, :created_by_user_id, :updated_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                content_json = VALUES(content_json),
                updated_by_user_id = VALUES(updated_by_user_id),
                updated_at = CURRENT_TIMESTAMP
        ");
    }
    $stmt->execute([
        ':section_key' => 'store_settings',
        ':content_json' => $json,
        ':created_by_user_id' => $userId,
        ':updated_by_user_id' => $userId,
    ]);
    return ['ok' => true, 'message' => 'Ajustes guardados.'];
} catch (Throwable $e) {
    error_log('store_builder save_settings: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar los ajustes.'];
}
