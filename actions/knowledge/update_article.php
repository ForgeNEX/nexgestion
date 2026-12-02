<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$articleId = (int) ($_POST['id'] ?? 0);
$bookId = (int) ($_POST['book_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$summary = trim((string) ($_POST['summary'] ?? ''));
$status = knowledge_normalize_status((string) ($_POST['status'] ?? 'draft'));
$visibility = knowledge_normalize_visibility((string) ($_POST['visibility'] ?? 'internal'));
$ownerUserId = (int) ($_POST['owner_user_id'] ?? 0);
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));

if ($articleId <= 0) {
    return ['ok' => false, 'error' => 'Artículo inválido.'];
}
if ($bookId <= 0) {
    return ['ok' => false, 'error' => 'Debes elegir una biblioteca.'];
}
if ($title === '') {
    return ['ok' => false, 'error' => 'El título del artículo es obligatorio.'];
}

$bookStmt = $pdo->prepare('SELECT id FROM knowledge_books WHERE id = :id LIMIT 1');
$bookStmt->execute([':id' => $bookId]);
if (!(int) $bookStmt->fetchColumn()) {
    return ['ok' => false, 'error' => 'La biblioteca seleccionada no existe.'];
}
$publicationError = knowledge_validate_article_publication($pdo, $bookId, $status, $visibility);
if ($publicationError !== null) {
    return ['ok' => false, 'error' => $publicationError];
}

$slugBase = knowledge_slugify((string) ($_POST['slug'] ?? $title));
$slug = $slugBase;
$seq = 2;
$checkStmt = $pdo->prepare('SELECT COUNT(*) FROM knowledge_articles WHERE book_id = :book_id AND slug = :slug AND id <> :id');
while (true) {
    $checkStmt->execute([
        ':book_id' => $bookId,
        ':slug' => $slug,
        ':id' => $articleId,
    ]);
    if ((int) $checkStmt->fetchColumn() === 0) {
        break;
    }
    $slug = $slugBase . '-' . $seq;
    $seq++;
}

try {
    $stmt = $pdo->prepare("
        UPDATE knowledge_articles
        SET book_id = :book_id,
            slug = :slug,
            title = :title,
            summary = :summary,
            status = :status,
            visibility = :visibility,
            owner_user_id = :owner_user_id,
            updated_by_user_id = :updated_by_user_id,
            published_at = :published_at,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");
    $stmt->execute([
        ':id' => $articleId,
        ':book_id' => $bookId,
        ':slug' => $slug,
        ':title' => $title,
        ':summary' => $summary !== '' ? $summary : null,
        ':status' => $status,
        ':visibility' => $visibility,
        ':owner_user_id' => max(0, $ownerUserId),
        ':updated_by_user_id' => $currentUserId,
        ':published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
    ]);
    knowledge_append_activity($pdo, 'article', $articleId, 'article.updated', $currentUserId, ['title' => $title]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('knowledge/update_article: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el artículo.'];
}
