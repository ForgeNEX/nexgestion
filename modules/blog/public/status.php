<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * BLOG · public/status.php — estado público del módulo (JSON).
 */

if (!isset($GLOBALS['pdo'])) {
    foreach ([__DIR__ . '/../../../db.php', __DIR__ . '/../../db.php'] as $f) {
        if (is_file($f)) { require_once $f; break; }
    }
}
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo   = $GLOBALS['pdo'];
    $blogs = (int)$pdo->query('SELECT COUNT(*) FROM blog_blogs')->fetchColumn();
    $posts = (int)$pdo->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn();
    echo json_encode(['ok' => true, 'module' => 'blog', 'blogs' => $blogs, 'posts' => $posts, 'version' => '1.1.2']);
} catch (Throwable $e) {
    error_log('[blog status] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Servicio no disponible']);
}
