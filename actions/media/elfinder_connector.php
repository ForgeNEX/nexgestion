<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/** @var PDO $pdo */
/** @var array<string,mixed> $current_user */
/** @var int|null $current_group_id */
/** @var App\Modulos\GestorModulos $gestor_modulos */

declare(strict_types=1);

use App\Media\MediaEntityAccess;
use App\Media\MediaQuota;

$vendorPhpDir = __DIR__ . '/../../assets/vendor/elfinder/php';
$autoload = $vendorPhpDir . '/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'elFinder no está instalado en assets/vendor/elfinder.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once $autoload;

$userId = (int) ($current_user['id'] ?? 0);
$groupId = $current_group_id !== null ? (int) $current_group_id : null;
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['error' => 'Sesión no válida.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$cmd = strtolower(trim((string) ($_REQUEST['cmd'] ?? 'open')));
$writeCommands = [
    'upload', 'mkdir', 'mkfile', 'rename', 'rm', 'paste', 'duplicate',
    'resize', 'extract', 'archive', 'put',
];
$isWriteCommand = in_array($cmd, $writeCommands, true);
$canWrite = $gestor_modulos->tienePermiso('crm_core', 'media.crear', $groupId);
if (function_exists('app_env')) {
    $mediaReadonly = filter_var((string) app_env('MEDIA_ELFINDER_READONLY', '0'), FILTER_VALIDATE_BOOLEAN);
    if ($mediaReadonly) {
        $canWrite = false;
    }
}
if ($isWriteCommand && !$canWrite) {
    http_response_code(403);
    echo json_encode(['error' => 'No tienes permisos para modificar archivos.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$contextEntityType = strtolower(trim((string) ($_GET['entity_type'] ?? '')));
$contextEntityId = (int) ($_GET['entity_id'] ?? 0);
$contextLock = ((int) ($_GET['lock_context'] ?? 0)) === 1;
$folder = trim((string) ($_GET['folder'] ?? ''));
$folder = preg_replace('#[\\\\/]+#', '/', $folder ?? '');
$folder = trim((string) $folder, '/');
$lockFolder = ((int) ($_GET['lock_folder'] ?? 0)) === 1;
$normalizeEntityFolder = static function (string $entityType): string {
    $entityType = strtolower(trim($entityType));
    if ($entityType === '') {
        return '';
    }
    if (preg_match('/^[a-z0-9_]+$/', $entityType) !== 1) {
        return '';
    }
    return $entityType;
};

if ($contextLock && $contextEntityType !== '' && $contextEntityId > 0) {
    $entityAccess = MediaEntityAccess::resolve($gestor_modulos, [
        'entity_type' => $contextEntityType,
        'entity_id' => $contextEntityId,
        'user_id' => $userId,
        'group_id' => $groupId,
        'write_requested' => $isWriteCommand,
    ]);
    if (!empty($entityAccess['recognized']) && empty($entityAccess['can_view'])) {
        http_response_code(!empty($entityAccess['not_found']) ? 404 : 403);
        echo json_encode(['error' => (string) ($entityAccess['message'] ?: 'No tienes acceso a los archivos de esta entidad.')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($isWriteCommand && !empty($entityAccess['recognized']) && empty($entityAccess['can_write'])) {
        http_response_code(403);
        echo json_encode(['error' => 'La carpeta es de solo lectura para este usuario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

$basePath = realpath(__DIR__ . '/../../uploads');
if (!is_string($basePath) || $basePath === '') {
    $basePath = __DIR__ . '/../../uploads';
}
$mediaRoot = rtrim($basePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'media';
if (!is_dir($mediaRoot)) {
    @mkdir($mediaRoot, 0755, true);
}

$rootPath = $mediaRoot;
$rootAlias = 'Medios';
if (
    $contextLock
    && $contextEntityId > 0
    && ($contextFolderKey = $normalizeEntityFolder($contextEntityType)) !== ''
) {
    $contextFolder = $contextFolderKey . DIRECTORY_SEPARATOR . $contextEntityId;
    if ($contextFolderKey === 'task') {
        require_once __DIR__ . '/../tareas/_task_utils.php';
        if (!tareas_entity_exists($pdo, 'tasks', $contextEntityId)) {
            http_response_code(404);
            echo json_encode(['error' => 'Tarea no encontrada.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if ($isWriteCommand && !tareas_usuario_puede_operar($pdo, $contextEntityId, $userId)) {
            http_response_code(403);
            echo json_encode(['error' => 'La tarea es de solo lectura para este usuario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }
    if ($contextFolderKey === 'expense') {
        $expenseStmt = $pdo->prepare('SELECT expense_date FROM core_expenses WHERE id = :id AND group_id = :group_id LIMIT 1');
        $expenseStmt->execute([':id' => $contextEntityId, ':group_id' => $groupId]);
        $expenseDate = (string) $expenseStmt->fetchColumn();
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expenseDate)) {
            http_response_code(404);
            echo json_encode(['error' => 'Gasto no encontrado en el espacio de trabajo.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $contextFolder = 'expenses' . DIRECTORY_SEPARATOR . $expenseDate . DIRECTORY_SEPARATOR . $contextEntityId;
    }
    $rootPath = $mediaRoot . DIRECTORY_SEPARATOR . $contextFolder;
    if (!is_dir($rootPath)) {
        @mkdir($rootPath, 0755, true);
    }
    $rootAlias = 'Archivos del registro';
}
if ($lockFolder && $folder !== '') {
    if (preg_match('#^[a-zA-Z0-9._/-]+$#', $folder) !== 1 || str_contains($folder, '..')) {
        http_response_code(400);
        echo json_encode(['error' => 'Carpeta no permitida.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    $rootPath = $mediaRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $folder);
    if (!is_dir($rootPath)) {
        @mkdir($rootPath, 0755, true);
    }
    $rootAlias = 'Archivos de carpeta';
}

$thumbPath = $mediaRoot . DIRECTORY_SEPARATOR . '.tmb';
$trashPath = $mediaRoot . DIRECTORY_SEPARATOR . '.trash';
if (!is_dir($thumbPath)) {
    @mkdir($thumbPath, 0755, true);
}
if (!is_dir($trashPath)) {
    @mkdir($trashPath, 0755, true);
}

$toWebPath = static function (string $absPath): string {
    $norm = str_replace('\\', '/', $absPath);
    $needle = '/uploads/';
    $idx = stripos($norm, $needle);
    if ($idx === false) {
        return 'uploads/media/';
    }
    return ltrim(substr($norm, $idx + 1), '/');
};

$rootUrl = app_path($toWebPath($rootPath));
$thumbUrl = app_path($toWebPath($thumbPath));

$logger = static function (...$cbArgs) use ($pdo, $userId, $groupId): void {
    $cmdName = $cbArgs[0] ?? '';
    $result = $cbArgs[1] ?? [];
    $args = $cbArgs[2] ?? [];
    $safeCmd = strtolower(trim((string) $cmdName));
    $allowed = ['upload', 'mkdir', 'mkfile', 'rename', 'rm', 'paste', 'duplicate', 'resize', 'extract', 'archive', 'put'];
    if (!in_array($safeCmd, $allowed, true)) {
        return;
    }
    $payload = [];
    if (is_array($args)) {
        $payload['args'] = array_intersect_key($args, array_flip(['target', 'targets', 'dst', 'name', 'src']));
    }
    if (is_array($result)) {
        $payload['result'] = array_intersect_key($result, array_flip(['added', 'removed', 'changed']));
    }
    audit_log_staff_action($pdo, $userId, $groupId, 'media', 'elfinder_' . $safeCmd, $payload);
};

$mediaMaxUploadBytes = max(0, (int) (function_exists('app_env') ? app_env('MEDIA_MAX_UPLOAD_BYTES', 0) : 0));
$mediaQuota = MediaQuota::fromEnvironment(dirname(__DIR__, 2));

$uploadGuard = static function ($cmd, array &$result, array $args) use ($mediaMaxUploadBytes, $mediaQuota): bool {
    $files = $args['FILES']['upload'] ?? null;
    if (!is_array($files)) {
        return true;
    }

    $names = $files['name'] ?? [];
    $sizes = $files['size'] ?? [];
    if (!is_array($names) || !is_array($sizes)) {
        return true;
    }

    $incomingTotal = 0;
    foreach ($names as $idx => $name) {
        $size = (int) ($sizes[$idx] ?? 0);
        if ($size < 0) {
            $size = 0;
        }
        if ($mediaMaxUploadBytes > 0 && $size > $mediaMaxUploadBytes) {
            $result['error'] = ['Un archivo supera el tamaño máximo permitido.'];
            return false;
        }
        $incomingTotal += $size;
    }

    if (!$mediaQuota->accepts($incomingTotal)) {
        $result['error'] = ['No hay espacio disponible en la cuota de Medios. Vacía la papelera o solicita más capacidad.'];
        return false;
    }
    return true;
};

$uploadMaxSizeOpt = '0';
if ($mediaMaxUploadBytes > 0) {
    $uploadMaxSizeOpt = (string) $mediaMaxUploadBytes . 'B';
}

$opts = [
    'roots' => [
        [
            'driver' => 'LocalFileSystem',
            'path' => rtrim($rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR,
            'URL' => rtrim($rootUrl, '/') . '/',
            'alias' => $rootAlias,
            'tmbPath' => $thumbPath,
            'tmbURL' => rtrim($thumbUrl, '/') . '/',
            'trashHash' => 't1_Lw',
            'uploadDeny' => ['all'],
            'uploadAllow' => [
                'image', 'video', 'audio', 'application/pdf',
                'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'application/vnd.oasis.opendocument.text', 'application/vnd.oasis.opendocument.spreadsheet',
                'application/vnd.oasis.opendocument.presentation', 'text/plain', 'text/csv', 'application/json',
                'application/xml', 'text/xml', 'text/html', 'application/zip', 'application/x-zip-compressed',
                'application/rtf'
            ],
            'uploadOrder' => ['deny', 'allow'],
            'uploadMaxSize' => $uploadMaxSizeOpt,
            'acceptedName' => '/^[^\.].*/',
            'attributes' => [
                ['pattern' => '/\.php$/i', 'read' => false, 'write' => false, 'hidden' => true, 'locked' => true],
                ['pattern' => '/\.phtml$/i', 'read' => false, 'write' => false, 'hidden' => true, 'locked' => true],
                ['pattern' => '/\.phar$/i', 'read' => false, 'write' => false, 'hidden' => true, 'locked' => true],
                ['pattern' => '/\.sh$/i', 'read' => false, 'write' => false, 'hidden' => true, 'locked' => true],
                ['pattern' => '/^\./', 'read' => false, 'write' => false, 'hidden' => true, 'locked' => true],
            ],
            'disabled' => $canWrite ? [] : ['archive', 'extract', 'resize', 'mkfile', 'paste', 'rm', 'rename', 'mkdir', 'upload', 'duplicate', 'put'],
            'bind' => [
                'upload.pre' => $uploadGuard,
                'upload mkdir mkfile rename rm paste duplicate resize extract archive put' => $logger,
            ],
            'winHashFix' => DIRECTORY_SEPARATOR !== '/',
        ],
        [
            'id' => '1',
            'driver' => 'Trash',
            'path' => rtrim($trashPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR,
            'tmbPath' => $thumbPath,
            'tmbURL' => rtrim($thumbUrl, '/') . '/',
            'winHashFix' => DIRECTORY_SEPARATOR !== '/',
            'uploadDeny' => ['all'],
            'uploadAllow' => ['image', 'video', 'audio', 'text/plain', 'application/pdf'],
            'uploadOrder' => ['deny', 'allow'],
            'disabled' => ['upload', 'mkdir', 'mkfile'],
        ],
    ],
];

$connector = new elFinderConnector(new elFinder($opts));
$connector->run();
