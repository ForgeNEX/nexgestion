<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$pageId = (int) ($_POST['id'] ?? $_POST['page_id'] ?? 0);
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));
$result = knowledge_publish_page(
    $pdo,
    $pageId,
    $currentUserId,
    (string) ($_POST['publication_note'] ?? '')
);

return [
    'ok' => (bool) ($result['ok'] ?? false),
    'error' => $result['error'] ?? null,
];
