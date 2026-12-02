<?php
// gestor_rrss/actions/inbox_delete.php — Elimina un comentario (solo tipo
// comentario; la confirmación destructiva vive en el front). Borra la fila.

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
    if ($it['tipo'] !== 'comentario') {
        return ['ok' => false, 'error' => 'Solo se pueden eliminar comentarios.'];
    }

    gr_api_call($pdo, 'DELETE', '/interactions/' . ($it['api_id'] ?: $id), []);
    $pdo->prepare('DELETE FROM gr_interacciones WHERE id = ?')->execute([$id]);

    return ['ok' => true, 'id' => $id,
            'message' => 'Comentario de ' . ($it['autor'] ?? 'usuario') . ' eliminado.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_delete] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el comentario: ' . $e->getMessage()];
}
