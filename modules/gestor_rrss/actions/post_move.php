<?php
// gestor_rrss · post_move — drag & drop del calendario: mueve un post a otra
// fecha conservando la hora original (o 10:00 si no tenía). Solo borrador/programado.
// convertir=1: un borrador sin fecha pasa a estado 'programado' con la nueva fecha.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_calendario', 'permission' => 'rrss_calendario.editar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$marca = gr_active_brand($pdo);
if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

$postId = (int) ($_POST['id'] ?? 0);
$fecha = trim((string) ($_POST['fecha'] ?? ''));
$convertir = (int) ($_POST['convertir'] ?? 0) === 1;

if ($postId <= 0) { return ['ok' => false, 'error' => 'Publicación no indicada.']; }
if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m)
    || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
    return ['ok' => false, 'error' => 'Fecha no válida (formato AAAA-MM-DD).'];
}

// Aislamiento: el post debe ser de la marca activa
$st = $pdo->prepare('SELECT * FROM gr_posts WHERE id = ? AND marca_id = ?');
$st->execute([$postId, (int) $marca['id']]);
$post = $st->fetch(PDO::FETCH_ASSOC);
if (!$post) { return ['ok' => false, 'error' => 'Publicación no encontrada en la marca activa.']; }

$estado = (string) $post['estado'];
if (!in_array($estado, ['borrador', 'programado'], true)) {
    return ['ok' => false, 'error' => 'Solo se pueden mover borradores o publicaciones programadas.'];
}

// Conservar la hora previa de scheduled_at; si no tenía, 10:00
$hora = '10:00:00';
if (!empty($post['scheduled_at']) && preg_match('/\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2}(:\d{2})?)/', (string) $post['scheduled_at'], $hm)) {
    $hora = strlen($hm[1]) === 5 ? $hm[1] . ':00' : $hm[1];
}
$scheduledAt = $fecha . ' ' . $hora;

$nuevoEstado = $estado;
if ($convertir && $estado === 'borrador') { $nuevoEstado = 'programado'; }

$pdo->prepare('UPDATE gr_posts SET scheduled_at = ?, estado = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
    ->execute([$scheduledAt, $nuevoEstado, $postId]);

if ($nuevoEstado !== $estado) {
    gr_evento($pdo, 'post.programado', (int) $marca['id'],
        'Borrador programado desde el calendario para el ' . $scheduledAt,
        ['post_id' => $postId, 'scheduled_at' => $scheduledAt], null, 'post', $postId);
    $msg = 'Borrador programado para el ' . date('d/m/Y H:i', strtotime($scheduledAt)) . '.';
} else {
    $msg = 'Publicación movida al ' . date('d/m/Y H:i', strtotime($scheduledAt)) . '.';
}

return ['ok' => true, 'message' => $msg, 'scheduled_at' => $scheduledAt, 'estado' => $nuevoEstado];
