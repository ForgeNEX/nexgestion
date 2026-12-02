<?php
// gestor_rrss · post_publish_now — publica ya un post (borrador/programado o
// reintento de parcial/fallido) en todos sus destinos pendientes.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_posts', 'permission' => 'rrss_posts.editar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/jobs.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$marca = gr_active_brand($pdo);
if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

$postId = (int) ($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM gr_posts WHERE id = ? AND marca_id = ?');
$st->execute([$postId, (int) $marca['id']]);
$post = $st->fetch(PDO::FETCH_ASSOC);
if (!$post) { return ['ok' => false, 'error' => 'Publicación no encontrada en la marca activa.']; }
if (!in_array($post['estado'], ['borrador', 'programado', 'parcial', 'fallido'], true)) {
    return ['ok' => false, 'error' => 'Este estado no admite publicación directa (' . $post['estado'] . ').'];
}

$chk = $pdo->prepare('SELECT COUNT(*) FROM gr_post_destinos WHERE post_id = ?');
$chk->execute([$postId]);
if ((int) $chk->fetchColumn() === 0) {
    return ['ok' => false, 'error' => 'El post no tiene cuentas de destino: edítalo y selecciona al menos una.'];
}

$res = gr_publish_post($pdo, $post);
$total = $res['ok'] + $res['fail'];
$msg = 'Resultado: ' . $res['estado'] . ' (' . $res['ok'] . '/' . $total . ' cuentas publicadas';
$msg .= $res['fail'] > 0 ? ', ' . $res['fail'] . ' fallidas — puedes reintentar).' : ').';

return ['ok' => true, 'message' => $msg, 'estado' => $res['estado']];
