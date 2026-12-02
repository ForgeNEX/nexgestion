<?php
// gestor_rrss · post_unpublish — "retira" una publicación ya publicada:
// destinos publicados → 'retirado' (unpublish simulado en la API) y el post a
// 'cancelado' (el enum de gr_posts no incluye 'retirado'; los destinos sí lo
// registran y el badge lo muestra). Acepta cuenta_id opcional para retirar
// solo de una cuenta; sin cuenta_id retira de todas.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_posts', 'permission' => 'rrss_posts.editar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$marca = gr_active_brand($pdo);
if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

$postId = (int) ($_POST['id'] ?? 0);
$cuentaId = (int) ($_POST['cuenta_id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM gr_posts WHERE id = ? AND marca_id = ?');
$st->execute([$postId, (int) $marca['id']]);
$post = $st->fetch(PDO::FETCH_ASSOC);
if (!$post) { return ['ok' => false, 'error' => 'Publicación no encontrada en la marca activa.']; }
if (!in_array($post['estado'], ['publicado', 'parcial'], true)) {
    return ['ok' => false, 'error' => 'Solo se pueden retirar publicaciones publicadas (total o parcialmente).'];
}

// Unpublish (simulado): marcar destinos publicados como retirados.
if ($cuentaId > 0) {
    $q = $pdo->prepare("UPDATE gr_post_destinos SET estado = 'retirado'
                        WHERE post_id = ? AND cuenta_id = ? AND estado = 'publicado'");
    $q->execute([$postId, $cuentaId]);
    $n = $q->rowCount();
    if ($n === 0) { return ['ok' => false, 'error' => 'Esa cuenta no tiene el post publicado.']; }
} else {
    $q = $pdo->prepare("UPDATE gr_post_destinos SET estado = 'retirado' WHERE post_id = ? AND estado = 'publicado'");
    $q->execute([$postId]);
    $n = $q->rowCount();
}

// Consolidar estado del post: si queda algo publicado → parcial; si no → cancelado.
$chk = $pdo->prepare("SELECT COUNT(*) FROM gr_post_destinos WHERE post_id = ? AND estado = 'publicado'");
$chk->execute([$postId]);
$quedan = (int) $chk->fetchColumn();
$nuevoEstado = $quedan > 0 ? 'parcial' : 'cancelado';
$pdo->prepare('UPDATE gr_posts SET estado = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
    ->execute([$nuevoEstado, $postId]);

gr_evento($pdo, 'post.fallido', (int) $marca['id'], 'Publicación retirada de ' . $n . ' cuenta(s)',
          ['post_id' => $postId, 'retiradas' => $n], null, 'post', $postId);

$msg = $quedan > 0
    ? 'Retirada de ' . $n . ' cuenta(s); el post sigue publicado en ' . $quedan . ' y queda en estado parcial.'
    : 'Publicación retirada de ' . $n . ' cuenta(s). Los destinos quedan como «retirado» y el post como «cancelado».';
return ['ok' => true, 'message' => $msg];
