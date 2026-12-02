<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$bookId = (int) ($_POST['id'] ?? 0);
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));
if ($bookId <= 0) {
    return ['ok' => false, 'error' => 'Biblioteca inválida.'];
}

$childStmt = $pdo->prepare('SELECT COUNT(*) FROM knowledge_articles WHERE book_id = :book_id');
$childStmt->execute([':book_id' => $bookId]);
if ((int) $childStmt->fetchColumn() > 0) {
    return ['ok' => false, 'error' => 'No puedes eliminar una biblioteca con artículos asignados.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM knowledge_books WHERE id = :id');
    $stmt->execute([':id' => $bookId]);
    knowledge_append_activity($pdo, 'book', $bookId, 'book.deleted', $currentUserId, []);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('knowledge/delete_book: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la biblioteca.'];
}
