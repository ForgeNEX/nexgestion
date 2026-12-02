<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_landing.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

$sectionKey = strtolower(trim((string) ($_POST['section_key'] ?? '')));
$contentRaw = (string) ($_POST['content_json'] ?? '');

if ($sectionKey === '' || $contentRaw === '') {
    return ['ok' => false, 'error' => 'Faltan datos de sección.'];
}

$decoded = json_decode($contentRaw, true);
if (!is_array($decoded)) {
    return ['ok' => false, 'error' => 'Formato JSON inválido.'];
}

$json = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!is_string($json) || $json === '') {
    return ['ok' => false, 'error' => 'No se pudo serializar la sección.'];
}

$userId = isset($current_user_id) ? (int) $current_user_id : null;

try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("
            INSERT INTO mod_store_builder_sections (section_key, content_json, created_by_user_id, updated_by_user_id)
            VALUES (:section_key, :content_json, :created_by_user_id, :updated_by_user_id)
            ON CONFLICT(section_key) DO UPDATE SET
                content_json = excluded.content_json,
                updated_by_user_id = excluded.updated_by_user_id,
                updated_at = CURRENT_TIMESTAMP
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO mod_store_builder_sections (section_key, content_json, created_by_user_id, updated_by_user_id)
            VALUES (:section_key, :content_json, :created_by_user_id, :updated_by_user_id)
            ON DUPLICATE KEY UPDATE
                content_json = VALUES(content_json),
                updated_by_user_id = VALUES(updated_by_user_id),
                updated_at = CURRENT_TIMESTAMP
        ");
    }
    $stmt->execute([
        ':section_key' => $sectionKey,
        ':content_json' => $json,
        ':created_by_user_id' => $userId,
        ':updated_by_user_id' => $userId,
    ]);
    return ['ok' => true, 'error' => null, 'message' => 'Sección guardada.'];
} catch (Throwable $e) {
    error_log('store_builder save_section: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la sección.'];
}

