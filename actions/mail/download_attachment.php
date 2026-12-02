<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../src/Mail/MailboxSchema.php';
require_once __DIR__ . '/../../src/Mail/EmailAttachmentService.php';

use App\Mail\EmailAttachmentService;

auth_start_session(true);

$viewerUserId = (int) ($_SESSION['user_id'] ?? 0);
$viewerGroupId = (int) ($_SESSION['group_id'] ?? 0);
if ($viewerUserId <= 0) {
    http_response_code(401);
    echo 'Sesión requerida';
    exit;
}

$attachmentId = max(0, (int) ($_GET['id'] ?? 0));
if ($attachmentId <= 0) {
    http_response_code(400);
    echo 'Adjunto no válido';
    exit;
}

$service = new EmailAttachmentService($pdo, dirname(__DIR__, 2));
$attachment = $service->findById($attachmentId);
if ($attachment === null) {
    http_response_code(404);
    echo 'Adjunto no encontrado';
    exit;
}

if ($viewerGroupId > 0 && max(0, (int) ($attachment['group_id'] ?? 0)) > 0 && $viewerGroupId !== (int) $attachment['group_id']) {
    http_response_code(403);
    echo 'Sin permisos';
    exit;
}

$resolved = $service->resolveRead($attachment);
if (($resolved['mode'] ?? '') === 'url' && trim((string) ($resolved['url'] ?? '')) !== '') {
    header('Location: ' . (string) $resolved['url'], true, 302);
    exit;
}

$path = trim((string) ($resolved['path'] ?? ''));
if ($path === '' || !is_file($path) || !is_readable($path)) {
    http_response_code(404);
    echo 'Adjunto no disponible';
    exit;
}

$mimeType = trim((string) ($attachment['mime_type'] ?? 'application/octet-stream'));
$name = trim((string) ($attachment['original_name'] ?? basename($path)));
if ($name === '') {
    $name = basename($path);
}

header('Content-Type: ' . $mimeType);
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"');
header('Content-Length: ' . (string) filesize($path));
readfile($path);
exit;
