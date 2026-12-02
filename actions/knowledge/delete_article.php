<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$articleId = (int) ($_POST['id'] ?? 0);
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));
if ($articleId <= 0) {
    return ['ok' => false, 'error' => 'Artículo inválido.'];
}

$childStmt = $pdo->prepare('SELECT COUNT(*) FROM knowledge_pages WHERE article_id = :article_id');
$childStmt->execute([':article_id' => $articleId]);
if ((int) $childStmt->fetchColumn() > 0) {
    return ['ok' => false, 'error' => 'No puedes eliminar un artículo con páginas asignadas.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM knowledge_articles WHERE id = :id');
    $stmt->execute([':id' => $articleId]);
    knowledge_append_activity($pdo, 'article', $articleId, 'article.deleted', $currentUserId, []);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('knowledge/delete_article: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el artículo.'];
}
