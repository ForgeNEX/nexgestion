<?php
// gestor_rrss/actions/inbox_read.php — Marca una interacción como gestionada.
// El modelo tiene 3 estados (nueva/respondida/archivada), así que "leída" se
// resuelve de forma honesta: si ya hay respuesta → 'respondida'; si no la hay
// → 'archivada' ("gestionada sin respuesta").

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_inbox', 'permission' => 'rrss_inbox.editar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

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
    if ($it['estado'] !== 'nueva') {
        return ['ok' => true, 'id' => $id, 'estado' => $it['estado'], 'message' => 'La interacción ya estaba gestionada.'];
    }

    if ($it['respuesta'] !== null && $it['respuesta'] !== '') {
        $pdo->prepare("UPDATE gr_interacciones SET estado = 'respondida' WHERE id = ?")->execute([$id]);
        return ['ok' => true, 'id' => $id, 'estado' => 'respondida', 'message' => 'Marcada como leída.'];
    }

    $pdo->prepare("UPDATE gr_interacciones SET estado = 'archivada' WHERE id = ?")->execute([$id]);
    return ['ok' => true, 'id' => $id, 'estado' => 'archivada', 'message' => 'Marcada como gestionada sin respuesta.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_read] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo marcar como leída: ' . $e->getMessage()];
}
