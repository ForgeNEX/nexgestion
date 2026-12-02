<?php
use App\Media\MediaLibrary;

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$viewerUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$groupName = strtolower(trim((string) (($current_user['group_name'] ?? '') ?: ($_SESSION['group_name'] ?? ''))));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
if (!$isAdminGroup || $viewerUserId <= 0) {
    return ['ok' => false, 'error' => 'Solo administradores pueden migrar recursos de proposals.'];
}

$projectRoot = dirname(__DIR__, 2);
$library = new MediaLibrary($pdo, $projectRoot);

$sources = [
    ['dir' => $projectRoot . '/modules/proposals/templates', 'entity_type' => 'proposal_template', 'ext' => 'html'],
    ['dir' => $projectRoot . '/modules/proposals/pdfs', 'entity_type' => 'proposal_pdf', 'ext' => 'pdf'],
];

$migrated = 0;
$skipped = 0;
$errors = [];

foreach ($sources as $src) {
    $dir = str_replace('/', DIRECTORY_SEPARATOR, (string) $src['dir']);
    if (!is_dir($dir)) {
        continue;
    }

    $files = scandir($dir);
    if (!is_array($files)) {
        continue;
    }

    foreach ($files as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $abs = $dir . DIRECTORY_SEPARATOR . $name;
        if (!is_file($abs)) {
            continue;
        }
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== (string) $src['ext']) {
            continue;
        }

        $check = $pdo->prepare('SELECT id FROM core_media WHERE entity_type = :entity_type AND entity_id = 1 AND original_name = :name LIMIT 1');
        $check->execute([
            ':entity_type' => (string) $src['entity_type'],
            ':name' => $name,
        ]);
        if ($check->fetchColumn() !== false) {
            $skipped++;
            continue;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'crm_media_');
        if (!is_string($tmp) || $tmp === '') {
            $errors[] = 'No se pudo preparar temporal para ' . $name;
            continue;
        }
        if (!copy($abs, $tmp)) {
            @unlink($tmp);
            $errors[] = 'No se pudo copiar ' . $name;
            continue;
        }

        $upload = $library->upload([
            'tmp_name' => $tmp,
            'name' => $name,
            'error' => UPLOAD_ERR_OK,
            'size' => (int) filesize($tmp),
        ], [
            'uploaded_by' => $viewerUserId,
            'entity_type' => (string) $src['entity_type'],
            'entity_id' => 1,
            'access_scope' => 'public',
            'allow_local_tmp' => true,
        ]);

        if (($upload['ok'] ?? false) === true) {
            $migrated++;
        } else {
            @unlink($tmp);
            $errors[] = 'Error migrando ' . $name . ': ' . (string) ($upload['error'] ?? 'desconocido');
        }
    }
}

return [
    'ok' => true,
    'error' => null,
    'migrated' => $migrated,
    'skipped' => $skipped,
    'errors' => $errors,
];
