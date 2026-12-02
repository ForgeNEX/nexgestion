<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$bookId = (int) ($_POST['id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$status = knowledge_normalize_status((string) ($_POST['status'] ?? 'draft'));
$visibility = knowledge_normalize_visibility((string) ($_POST['visibility'] ?? 'internal'));
$ownerUserId = (int) ($_POST['owner_user_id'] ?? 0);
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));

if ($bookId <= 0) {
    return ['ok' => false, 'error' => 'Biblioteca inválida.'];
}
if ($title === '') {
    return ['ok' => false, 'error' => 'El título de la biblioteca es obligatorio.'];
}

$slugBase = knowledge_slugify((string) ($_POST['slug'] ?? $title));
$slug = $slugBase;
$seq = 2;
$checkStmt = $pdo->prepare('SELECT COUNT(*) FROM knowledge_books WHERE slug = :slug AND id <> :id');
while (true) {
    $checkStmt->execute([':slug' => $slug, ':id' => $bookId]);
    if ((int) $checkStmt->fetchColumn() === 0) {
        break;
    }
    $slug = $slugBase . '-' . $seq;
    $seq++;
}

try {
    $stmt = $pdo->prepare("
        UPDATE knowledge_books
        SET slug = :slug,
            title = :title,
            description = :description,
            status = :status,
            visibility = :visibility,
            owner_user_id = :owner_user_id,
            updated_by_user_id = :updated_by_user_id,
            published_at = :published_at,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");
    $stmt->execute([
        ':id' => $bookId,
        ':slug' => $slug,
        ':title' => $title,
        ':description' => $description !== '' ? $description : null,
        ':status' => $status,
        ':visibility' => $visibility,
        ':owner_user_id' => max(0, $ownerUserId),
        ':updated_by_user_id' => $currentUserId,
        ':published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
    ]);
    knowledge_append_activity($pdo, 'book', $bookId, 'book.updated', $currentUserId, ['title' => $title]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('knowledge/update_book: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la biblioteca.'];
}
