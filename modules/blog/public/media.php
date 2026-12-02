<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * BLOG · public/media.php — sirve imágenes de blog/storage (público: las
 * imágenes se ven desde la web del cliente). Guard realpath contra traversal.
 */

require_once __DIR__ . '/../includes/helpers.php';

$rel = (string)($_GET['f'] ?? '');
$abs = $rel !== '' ? bg_storage_path($rel) : null;

if ($abs === null || !is_file($abs)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    exit;
}

$types = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'avif' => 'image/avif',
    'svg'  => 'image/svg+xml',
];
$ext = strtolower((string)pathinfo($abs, PATHINFO_EXTENSION));
if (!isset($types[$ext])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    exit;
}

header('Content-Type: ' . $types[$ext]);
header('Cache-Control: public, max-age=86400');
header('Content-Length: ' . (string)filesize($abs));
readfile($abs);
