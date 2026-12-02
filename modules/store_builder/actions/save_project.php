<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_design.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);

$projectRaw = (string) ($_POST['project_json'] ?? '');
$htmlRaw = (string) ($_POST['html'] ?? '');
$cssRaw = (string) ($_POST['css'] ?? '');

if ($projectRaw === '') {
    return ['ok' => false, 'error' => 'Proyecto vacío.'];
}

$projectDecoded = json_decode($projectRaw, true);
if (!is_array($projectDecoded)) {
    return ['ok' => false, 'error' => 'Proyecto inválido.'];
}

$payload = [
    'project' => $projectDecoded,
    'html' => $htmlRaw,
    'css' => $cssRaw,
];
$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!is_string($json) || $json === '') {
    return ['ok' => false, 'error' => 'No se pudo serializar el proyecto.'];
}

$userId = isset($current_user_id) ? (int) $current_user_id : null;

try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("
            INSERT INTO mod_store_builder_sections (section_key, content_json, created_by_user_id, updated_by_user_id)
            VALUES ('grapes_project', :content_json, :created_by_user_id, :updated_by_user_id)
            ON CONFLICT(section_key) DO UPDATE SET
                content_json = excluded.content_json,
                updated_by_user_id = excluded.updated_by_user_id,
                updated_at = CURRENT_TIMESTAMP
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO mod_store_builder_sections (section_key, content_json, created_by_user_id, updated_by_user_id)
            VALUES ('grapes_project', :content_json, :created_by_user_id, :updated_by_user_id)
            ON DUPLICATE KEY UPDATE
                content_json = VALUES(content_json),
                updated_by_user_id = VALUES(updated_by_user_id),
                updated_at = CURRENT_TIMESTAMP
        ");
    }

    $stmt->execute([
        ':content_json' => $json,
        ':created_by_user_id' => $userId,
        ':updated_by_user_id' => $userId,
    ]);

    return ['ok' => true, 'message' => 'Proyecto guardado.'];
} catch (Throwable $e) {
    error_log('store_builder save_project: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el proyecto.'];
}
