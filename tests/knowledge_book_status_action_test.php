<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $baseDir . '/actions/knowledge/_knowledge_utils.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
knowledge_bootstrap_schema($pdo);
$pdo->exec("INSERT INTO knowledge_books (slug, title, description, status, visibility, owner_user_id, created_by_user_id, updated_by_user_id) VALUES ('operativa', 'Operativa', 'No se debe perder', 'draft', 'internal', 9, 3, 3)");

$_POST = ['id' => 1, 'status' => 'published'];
$current_user_id = 27;
$result = require $baseDir . '/actions/knowledge/update_book_status.php';
$book = $pdo->query('SELECT title, description, status, visibility, owner_user_id, updated_by_user_id, published_at FROM knowledge_books WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
$activity = $pdo->query("SELECT event_type FROM knowledge_activity WHERE entity_type = 'book' AND entity_id = 1 ORDER BY id DESC LIMIT 1")->fetchColumn();

$assert(!empty($result['ok']), 'La acción de estado actualiza una biblioteca existente.');
$assert(
    is_array($book)
        && $book['status'] === 'published'
        && $book['title'] === 'Operativa'
        && $book['description'] === 'No se debe perder'
        && $book['visibility'] === 'internal'
        && (int) $book['owner_user_id'] === 9
        && (int) $book['updated_by_user_id'] === 27
        && trim((string) $book['published_at']) !== '',
    'La mutación conserva los campos editoriales y registra el responsable y la publicación.'
);
$assert($activity === 'book.status_updated', 'La transición de estado queda auditada en la actividad del libro.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
