<?php
// gestor_rrss · post_duplicate — duplica una publicación como borrador
// (media/hashtags/menciones copiados y destinos re-creados en pendiente).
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

try {
    $pdo->prepare("INSERT INTO gr_posts (marca_id, texto, link, ubicacion, tipo, media_json, hashtags_json,
                    menciones_json, estado, origen, created_by)
                   VALUES (?,?,?,?,?,?,?,?, 'borrador', ?, ?)")
        ->execute([(int) $marca['id'], $post['texto'], $post['link'], $post['ubicacion'], $post['tipo'],
                   $post['media_json'], $post['hashtags_json'], $post['menciones_json'],
                   $post['origen'], gr_current_user_id()]);
    $nuevoId = (int) $pdo->lastInsertId();
    $dest = $pdo->prepare('SELECT cuenta_id, texto_adaptado FROM gr_post_destinos WHERE post_id = ?');
    $dest->execute([$postId]);
    foreach ($dest->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $pdo->prepare("INSERT INTO gr_post_destinos (post_id, cuenta_id, estado, texto_adaptado)
                       VALUES (?, ?, 'pendiente', ?)")
            ->execute([$nuevoId, (int) $d['cuenta_id'], $d['texto_adaptado']]);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo duplicar: ' . $e->getMessage()];
}

return ['ok' => true, 'message' => 'Publicación duplicada como borrador (#' . $nuevoId . ').', 'id' => $nuevoId];
