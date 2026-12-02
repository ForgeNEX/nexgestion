<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$pageId = (int) ($_POST['id'] ?? 0);
$sortOrder = max(1, (int) ($_POST['sort_order'] ?? 10));
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));

if ($pageId <= 0) {
    return ['ok' => false, 'error' => 'Página inválida.'];
}

try {
    $stmt = $pdo->prepare("
        UPDATE knowledge_pages
        SET sort_order = :sort_order,
            updated_by_user_id = :updated_by_user_id,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");
    $stmt->execute([
        ':id' => $pageId,
        ':sort_order' => $sortOrder,
        ':updated_by_user_id' => $currentUserId,
    ]);
    knowledge_append_activity($pdo, 'page', $pageId, 'page.reordered', $currentUserId, ['sort_order' => $sortOrder]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('knowledge/update_page_order: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el orden de la página.'];
}
