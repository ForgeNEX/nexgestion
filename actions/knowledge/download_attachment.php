<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$attachmentId = (int) ($_GET['id'] ?? 0);
if ($attachmentId <= 0) {
    http_response_code(404);
    echo 'Adjunto no encontrado.';
    exit;
}

$stmt = $pdo->prepare('
    SELECT kpa.*, kp.status AS page_status, kp.book_id, kp.article_id,
           ka.status AS article_status, kb.status AS book_status
    FROM knowledge_page_attachments kpa
    INNER JOIN knowledge_pages kp ON kp.id = kpa.page_id
    INNER JOIN knowledge_articles ka ON ka.id = kp.article_id
    INNER JOIN knowledge_books kb ON kb.id = kp.book_id
    WHERE kpa.id = :id
    LIMIT 1
');
$stmt->execute([':id' => $attachmentId]);
$attachment = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if (!$attachment) {
    http_response_code(404);
    echo 'Adjunto no encontrado.';
    exit;
}

$viewerId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));
$canManage = false;
if (isset($gestor_modulos, $current_group_id) && is_object($gestor_modulos)) {
    $canManage = $gestor_modulos->tienePermiso('crm_core', 'knowledge.editar', (int) $current_group_id)
        || $gestor_modulos->tienePermiso('crm_core', 'knowledge.gestionar_miembros', (int) $current_group_id);
}
$accessPage = [
    'book_id' => (int) ($attachment['book_id'] ?? 0),
    'article_id' => (int) ($attachment['article_id'] ?? 0),
    'status' => (string) ($attachment['page_status'] ?? ''),
    'article_status' => (string) ($attachment['article_status'] ?? ''),
    'book_status' => (string) ($attachment['book_status'] ?? ''),
];
if (!knowledge_user_can_read_page($pdo, $accessPage, $viewerId, $canManage)) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

$path = trim((string) ($attachment['storage_path'] ?? ''));
$name = trim((string) ($attachment['original_name'] ?? basename($path)));
$mime = trim((string) ($attachment['mime_type'] ?? 'application/octet-stream'));
if ($path === '') {
    http_response_code(404);
    echo 'Adjunto no disponible.';
    exit;
}

$absolutePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
if (!is_file($absolutePath)) {
    http_response_code(404);
    echo 'Adjunto no disponible.';
    exit;
}

header('Content-Type: ' . ($mime !== '' ? $mime : 'application/octet-stream'));
header('Content-Length: ' . (string) filesize($absolutePath));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"');
readfile($absolutePath);
exit;
