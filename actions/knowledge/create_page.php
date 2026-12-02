<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$bookId = (int) ($_POST['book_id'] ?? 0);
$articleId = (int) ($_POST['article_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$summary = trim((string) ($_POST['summary'] ?? ''));
$status = knowledge_normalize_status((string) ($_POST['status'] ?? 'draft'));
$visibility = knowledge_normalize_visibility((string) ($_POST['visibility'] ?? 'internal'));
$ownerUserId = (int) ($_POST['owner_user_id'] ?? 0);
$sortOrderInput = (int) ($_POST['sort_order'] ?? 0);
$contentHtml = knowledge_sanitize_html((string) ($_POST['content_html'] ?? ''));
$contentJson = trim((string) ($_POST['content_json'] ?? ''));
$pageType = knowledge_normalize_page_type((string) ($_POST['page_type'] ?? 'general'));
$reviewDueAt = knowledge_normalize_iso_date((string) ($_POST['review_due_at'] ?? ''));
$expiresAt = knowledge_normalize_iso_date((string) ($_POST['expires_at'] ?? ''));
$contentHtml = $contentHtml !== '' ? $contentHtml : knowledge_page_template_html($pageType);
$contentText = knowledge_normalize_content_text($contentHtml, (string) ($_POST['content_text'] ?? ''));
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));

if ($status === 'published') {
    return ['ok' => false, 'error' => 'Guarda primero el borrador y publícalo mediante «Publicar revisión».'];
}

if ($bookId <= 0 || $articleId <= 0) {
    return ['ok' => false, 'error' => 'Debes elegir biblioteca y artículo.'];
}
if ($title === '') {
    return ['ok' => false, 'error' => 'El título de la página es obligatorio.'];
}

$articleStmt = $pdo->prepare('SELECT id, book_id FROM knowledge_articles WHERE id = :id LIMIT 1');
$articleStmt->execute([':id' => $articleId]);
$articleRow = $articleStmt->fetch(PDO::FETCH_ASSOC) ?: null;
if (!$articleRow || (int) ($articleRow['book_id'] ?? 0) !== $bookId) {
    return ['ok' => false, 'error' => 'El artículo seleccionado no pertenece a la biblioteca indicada.'];
}
$publicationError = knowledge_validate_page_publication($pdo, $bookId, $articleId, $status, $visibility);
if ($publicationError !== null) {
    return ['ok' => false, 'error' => $publicationError];
}

$slugBase = knowledge_slugify((string) ($_POST['slug'] ?? $title));
$slug = $slugBase;
$seq = 2;
$checkStmt = $pdo->prepare('SELECT COUNT(*) FROM knowledge_pages WHERE article_id = :article_id AND slug = :slug');
while (true) {
    $checkStmt->execute([':article_id' => $articleId, ':slug' => $slug]);
    if ((int) $checkStmt->fetchColumn() === 0) {
        break;
    }
    $slug = $slugBase . '-' . $seq;
    $seq++;
}

try {
    $sortStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM knowledge_pages WHERE article_id = :article_id');
    $sortStmt->execute([':article_id' => $articleId]);
    $sortOrder = $sortOrderInput > 0 ? $sortOrderInput : (((int) $sortStmt->fetchColumn()) + 10);

    $stmt = $pdo->prepare("
        INSERT INTO knowledge_pages (
            book_id, article_id, slug, title, summary, status, visibility, sort_order,
            content_html, content_json, content_text,
            page_type, review_due_at, expires_at,
            owner_user_id, created_by_user_id, updated_by_user_id, published_at, created_at, updated_at
        ) VALUES (
            :book_id, :article_id, :slug, :title, :summary, :status, :visibility, :sort_order,
            :content_html, :content_json, :content_text,
            :page_type, :review_due_at, :expires_at,
            :owner_user_id, :created_by_user_id, :updated_by_user_id, :published_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
        )
    ");
    $stmt->execute([
        ':book_id' => $bookId,
        ':article_id' => $articleId,
        ':slug' => $slug,
        ':title' => $title,
        ':summary' => $summary !== '' ? $summary : null,
        ':status' => $status,
        ':visibility' => $visibility,
        ':sort_order' => $sortOrder,
        ':content_html' => $contentHtml !== '' ? $contentHtml : null,
        ':content_json' => $contentJson !== '' ? $contentJson : null,
        ':content_text' => $contentText !== '' ? $contentText : null,
        ':page_type' => $pageType,
        ':review_due_at' => $reviewDueAt,
        ':expires_at' => $expiresAt,
        ':owner_user_id' => max(0, $ownerUserId),
        ':created_by_user_id' => $currentUserId,
        ':updated_by_user_id' => $currentUserId,
        ':published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
    ]);
    $pageId = (int) $pdo->lastInsertId();
    knowledge_append_activity($pdo, 'page', $pageId, 'page.created', $currentUserId, ['title' => $title]);
    return ['ok' => true, 'error' => null, 'page_id' => $pageId];
} catch (Throwable $e) {
    error_log('knowledge/create_page: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la página.'];
}
