<?php
// gestor_rrss/actions/inbox_hide.php — Oculta/muestra un comentario (toggle
// oculto 0/1; solo comentarios). En la plataforma real ocultaría el comentario
// del hilo público; aquí se refleja en el modelo y se simula la llamada API.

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
        return ['ok' => false, 'error' => 'Solo se pueden ocultar comentarios.'];
    }

    $nuevo = (int) $it['oculto'] === 1 ? 0 : 1;
    gr_api_call($pdo, 'POST', '/interactions/' . ($it['api_id'] ?: $id) . '/hide', ['hidden' => (bool) $nuevo]);
    $pdo->prepare('UPDATE gr_interacciones SET oculto = ? WHERE id = ?')->execute([$nuevo, $id]);

    return ['ok' => true, 'id' => $id, 'oculto' => $nuevo,
            'message' => $nuevo ? 'Comentario oculto al público.' : 'Comentario visible de nuevo.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_hide] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cambiar la visibilidad: ' . $e->getMessage()];
}
