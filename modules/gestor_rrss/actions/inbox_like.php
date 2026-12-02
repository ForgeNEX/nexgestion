<?php
// gestor_rrss/actions/inbox_like.php — Toggle de "Me gusta" de la marca sobre
// un comentario o una mención (likeado 0/1). Llamada API simulada en preview.

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_inbox', 'permission' => 'rrss_inbox.editar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : ($pdo ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

    $id = (int) ($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM gr_interacciones WHERE id = ?');
    $st->execute([$id]);
    $it = $st->fetch(PDO::FETCH_ASSOC);
    if (!$it || (int) $it['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Interacción no encontrada en la marca activa.'];
    }
    if (!in_array($it['tipo'], ['comentario', 'mencion'], true)) {
        return ['ok' => false, 'error' => 'Solo se puede dar "Me gusta" a comentarios y menciones.'];
    }

    $nuevo = (int) $it['likeado'] === 1 ? 0 : 1;
    gr_api_call($pdo, 'POST', '/interactions/' . ($it['api_id'] ?: $id) . '/like', ['liked' => (bool) $nuevo]);
    $pdo->prepare('UPDATE gr_interacciones SET likeado = ? WHERE id = ?')->execute([$nuevo, $id]);

    return ['ok' => true, 'id' => $id, 'likeado' => $nuevo,
            'message' => $nuevo ? 'Marcado como "Me gusta".' : '"Me gusta" retirado.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_like] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el "Me gusta": ' . $e->getMessage()];
}
