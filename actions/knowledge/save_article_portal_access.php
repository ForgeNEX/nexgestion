<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$articleId = (int) ($_POST['article_id'] ?? 0);
$clientIds = isset($_POST['client_ids']) && is_array($_POST['client_ids']) ? array_map('intval', $_POST['client_ids']) : [];
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));

if ($articleId <= 0) {
    return ['ok' => false, 'error' => 'Artículo inválido para portal.'];
}

$bookStmt = $pdo->prepare('SELECT book_id FROM knowledge_articles WHERE id = :id LIMIT 1');
$bookStmt->execute([':id' => $articleId]);
$bookId = (int) ($bookStmt->fetchColumn() ?: 0);
if ($bookId <= 0) {
    return ['ok' => false, 'error' => 'No se encontró el artículo indicado.'];
}

try {
    $pdo->beginTransaction();

    $pdo->prepare('DELETE FROM knowledge_portal_access WHERE article_id = :article_id')
        ->execute([':article_id' => $articleId]);

    $insert = $pdo->prepare("
        INSERT INTO knowledge_portal_access (
            client_id, book_id, article_id, granted_by_user_id, created_at
        ) VALUES (
            :client_id, :book_id, :article_id, :granted_by_user_id, CURRENT_TIMESTAMP
        )
    ");

    $seen = [];
    foreach ($clientIds as $clientId) {
        $clientId = (int) $clientId;
        if ($clientId <= 0 || isset($seen[$clientId])) {
            continue;
        }
        $seen[$clientId] = true;
        $insert->execute([
            ':client_id' => $clientId,
            ':book_id' => $bookId,
            ':article_id' => $articleId,
            ':granted_by_user_id' => $currentUserId,
        ]);
    }

    $pdo->commit();
    knowledge_append_activity($pdo, 'article', $articleId, 'article.portal_access_saved', $currentUserId, ['count' => count($seen)]);

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('knowledge/save_article_portal_access: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la publicación portal del artículo.'];
}
