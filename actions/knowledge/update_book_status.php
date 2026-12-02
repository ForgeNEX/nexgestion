<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$bookId = (int) ($_POST['id'] ?? 0);
$status = knowledge_normalize_status((string) ($_POST['status'] ?? 'draft'));
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));

if ($bookId <= 0) {
    return ['ok' => false, 'error' => 'Biblioteca inválida.'];
}

try {
    $bookStmt = $pdo->prepare('SELECT id, title, status FROM knowledge_books WHERE id = :id LIMIT 1');
    $bookStmt->execute([':id' => $bookId]);
    $book = $bookStmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($book)) {
        return ['ok' => false, 'error' => 'La biblioteca no existe.'];
    }

    $previousStatus = knowledge_normalize_status((string) ($book['status'] ?? 'draft'));
    $updateStmt = $pdo->prepare(
        'UPDATE knowledge_books
         SET status = :status,
             updated_by_user_id = :updated_by_user_id,
             published_at = :published_at,
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id'
    );
    $updateStmt->execute([
        ':id' => $bookId,
        ':status' => $status,
        ':updated_by_user_id' => $currentUserId,
        ':published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
    ]);

    if ($previousStatus !== $status) {
        knowledge_append_activity($pdo, 'book', $bookId, 'book.status_updated', $currentUserId, [
            'title' => (string) ($book['title'] ?? ''),
            'from' => $previousStatus,
            'to' => $status,
        ]);
    }

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('knowledge/update_book_status: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el estado de la biblioteca.'];
}
