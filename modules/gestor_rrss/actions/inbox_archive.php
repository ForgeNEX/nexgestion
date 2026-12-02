<?php
// gestor_rrss/actions/inbox_archive.php — Archiva una interacción de la marca
// activa (estado → 'archivada'; sale de la bandeja de pendientes).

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
    if ($it['estado'] === 'archivada') {
        return ['ok' => true, 'id' => $id, 'message' => 'La interacción ya estaba archivada.'];
    }

    $pdo->prepare("UPDATE gr_interacciones SET estado = 'archivada' WHERE id = ?")->execute([$id]);
    return ['ok' => true, 'id' => $id, 'estado' => 'archivada', 'message' => 'Interacción archivada.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_archive] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo archivar: ' . $e->getMessage()];
}
