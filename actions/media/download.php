<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
use App\Media\MediaLibrary;
use App\Modulos\GestorModulos;

$viewerUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$groupName = strtolower(trim((string) (($current_user['group_name'] ?? '') ?: ($_SESSION['group_name'] ?? ''))));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);

$mediaId = (int) ($_GET['id'] ?? 0);
if ($mediaId <= 0) {
    http_response_code(400);
    echo 'ID inválido';
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM core_media WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $mediaId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    http_response_code(404);
    echo 'Archivo no encontrado';
    exit;
}

$scope = strtolower(trim((string) ($row['access_scope'] ?? 'owner_admin')));
$entityAccess = false;
if ($scope === 'entity') {
    $entityType = strtolower(trim((string) ($row['entity_type'] ?? '')));
    $permission = match ($entityType) {
        'client' => 'clientes.ver',
        'prospect' => 'prospectos.ver',
        default => '',
    };
    $groupId = (int) ($_SESSION['group_id'] ?? ($current_user['group_id'] ?? 0));
    if ($permission !== '' && $groupId > 0) {
        $entityAccess = (new GestorModulos($pdo, dirname(__DIR__, 2)))
            ->tienePermiso('crm_core', $permission, $groupId);
    }
}
$library = new MediaLibrary($pdo, dirname(__DIR__, 2));
$allowed = $library->canView($row, $viewerUserId, $isAdminGroup, $entityAccess);
if (!$allowed) {
    http_response_code(403);
    echo 'Sin permisos';
    exit;
}

$path = str_replace('\\', '/', (string) ($row['path'] ?? ''));
$resolved = $library->resolveRead($path, 300);
if (($resolved['mode'] ?? '') === 'url' && !empty($resolved['url'])) {
    header('Location: ' . (string) $resolved['url'], true, 302);
    exit;
}
$absPath = (string) ($resolved['path'] ?? '');
if ($absPath === '' || !is_file($absPath)) {
    http_response_code(404);
    echo 'Archivo no disponible';
    exit;
}

$mime = trim((string) ($row['mime_type'] ?? 'application/octet-stream'));
$name = trim((string) ($row['original_name'] ?? basename($absPath)));
if ($name === '') {
    $name = basename($absPath);
}

header('Content-Type: ' . $mime);
$inline = (int) ($_GET['inline'] ?? 0) === 1 && str_starts_with(strtolower($mime), 'image/');
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $name) . '"');
header('Content-Length: ' . (string) filesize($absPath));
readfile($absPath);
exit;
