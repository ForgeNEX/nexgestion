<?php
// gestor_rrss · post_cancel — cancela una publicación programada.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_posts', 'permission' => 'rrss_posts.editar', 'methods' => ['POST']]);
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
if ($post['estado'] !== 'programado') {
    return ['ok' => false, 'error' => 'Solo se pueden cancelar publicaciones programadas.'];
}

$pdo->prepare("UPDATE gr_posts SET estado = 'cancelado', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([$postId]);

return ['ok' => true, 'message' => 'Publicación programada cancelada. Puedes duplicarla si quieres reprogramarla.'];
