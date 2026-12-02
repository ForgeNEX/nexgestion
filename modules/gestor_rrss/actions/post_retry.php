<?php
// gestor_rrss · post_retry — reintenta los destinos fallidos/pendientes de un
// post parcial o fallido (gr_publish_post ya solo procesa esos destinos).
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
if (!in_array($post['estado'], ['parcial', 'fallido'], true)) {
    return ['ok' => false, 'error' => 'Solo se pueden reintentar publicaciones en estado parcial o fallido.'];
}

$res = gr_publish_post($pdo, $post);
$total = $res['ok'] + $res['fail'];
$msg = 'Reintento completado: estado ' . $res['estado'] . ' (' . $res['ok'] . '/' . $total . ' cuentas publicadas';
$msg .= $res['fail'] > 0 ? ', ' . $res['fail'] . ' fallidas).' : ').';

return ['ok' => true, 'message' => $msg, 'estado' => $res['estado']];
