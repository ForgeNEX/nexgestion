<?php
// gestor_rrss · post_delete — elimina una publicación (y sus destinos) de la marca activa.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_posts', 'permission' => 'rrss_posts.eliminar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$marca = gr_active_brand($pdo);
if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

$postId = (int) ($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM gr_posts WHERE id = ? AND marca_id = ?');
$st->execute([$postId, (int) $marca['id']]);
$post = $st->fetch(PDO::FETCH_ASSOC);
if (!$post) { return ['ok' => false, 'error' => 'Publicación no encontrada en la marca activa.']; }

try {
    $pdo->prepare('DELETE FROM gr_post_destinos WHERE post_id = ?')->execute([$postId]);
    $pdo->prepare('DELETE FROM gr_posts WHERE id = ?')->execute([$postId]);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar: ' . $e->getMessage()];
}

return ['ok' => true, 'message' => 'Publicación eliminada.'];
