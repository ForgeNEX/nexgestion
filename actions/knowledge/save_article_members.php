<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$articleId = (int) ($_POST['article_id'] ?? 0);
$memberIds = isset($_POST['member_ids']) && is_array($_POST['member_ids']) ? array_map('intval', $_POST['member_ids']) : [];
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));

if ($articleId <= 0) {
    return ['ok' => false, 'error' => 'Artículo inválido para miembros.'];
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM knowledge_article_members WHERE article_id = :article_id')->execute([':article_id' => $articleId]);
    $insert = $pdo->prepare("
        INSERT INTO knowledge_article_members (article_id, user_id, role, created_at)
        VALUES (:article_id, :user_id, 'editor', CURRENT_TIMESTAMP)
    ");
    $seen = [];
    foreach ($memberIds as $userId) {
        $userId = (int) $userId;
        if ($userId <= 0 || isset($seen[$userId])) {
            continue;
        }
        $seen[$userId] = true;
        $insert->execute([
            ':article_id' => $articleId,
            ':user_id' => $userId,
        ]);
    }
    $pdo->commit();
    knowledge_append_activity($pdo, 'article', $articleId, 'article.members_saved', $currentUserId, ['count' => count($seen)]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('knowledge/save_article_members: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar los miembros del artículo.'];
}

