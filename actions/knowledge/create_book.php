<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$status = knowledge_normalize_status((string) ($_POST['status'] ?? 'draft'));
$visibility = knowledge_normalize_visibility((string) ($_POST['visibility'] ?? 'internal'));
$ownerUserId = (int) ($_POST['owner_user_id'] ?? 0);
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));

if ($title === '') {
    return ['ok' => false, 'error' => 'El título de la biblioteca es obligatorio.'];
}

$slugBase = knowledge_slugify((string) ($_POST['slug'] ?? $title));
$slug = $slugBase;
$seq = 2;
$checkStmt = $pdo->prepare('SELECT COUNT(*) FROM knowledge_books WHERE slug = :slug');
while (true) {
    $checkStmt->execute([':slug' => $slug]);
    if ((int) $checkStmt->fetchColumn() === 0) {
        break;
    }
    $slug = $slugBase . '-' . $seq;
    $seq++;
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO knowledge_books (
            slug, title, description, status, visibility,
            owner_user_id, created_by_user_id, updated_by_user_id, published_at, created_at, updated_at
        ) VALUES (
            :slug, :title, :description, :status, :visibility,
            :owner_user_id, :created_by_user_id, :updated_by_user_id,
            :published_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
        )
    ");
    $stmt->execute([
        ':slug' => $slug,
        ':title' => $title,
        ':description' => $description !== '' ? $description : null,
        ':status' => $status,
        ':visibility' => $visibility,
        ':owner_user_id' => max(0, $ownerUserId),
        ':created_by_user_id' => $currentUserId,
        ':updated_by_user_id' => $currentUserId,
        ':published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
    ]);
    $bookId = (int) $pdo->lastInsertId();
    knowledge_append_activity($pdo, 'book', $bookId, 'book.created', $currentUserId, ['title' => $title]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('knowledge/create_book: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la biblioteca.'];
}
