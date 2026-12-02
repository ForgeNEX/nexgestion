<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$pageId = (int) ($_POST['id'] ?? 0);
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));
if ($pageId <= 0) {
    return ['ok' => false, 'error' => 'Página inválida.'];
}

$stepsStmt = $pdo->prepare('SELECT COUNT(*) FROM knowledge_page_steps WHERE page_id = :page_id');
$stepsStmt->execute([':page_id' => $pageId]);
if ((int) $stepsStmt->fetchColumn() > 0) {
    return ['ok' => false, 'error' => 'No puedes eliminar una página que todavía tiene pasos.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM knowledge_pages WHERE id = :id');
    $stmt->execute([':id' => $pageId]);
    knowledge_append_activity($pdo, 'page', $pageId, 'page.deleted', $currentUserId, []);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('knowledge/delete_page: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la página.'];
}
