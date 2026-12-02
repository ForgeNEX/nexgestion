<?php
/**
 * PROYECTOS · actions/ticket_unlink.php — Desvincula un ticket del proyecto
 * (solo borra el enlace pj_ticket_links; el ticket del core no se toca).
 * Confirmación previa en la UI. Audita.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.editar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$l  = $id > 0 ? pj_fetch('pj_ticket_links', $id) : null;
if (!$l) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Vínculo de ticket no encontrado.'];
}

try {
    $pdo->prepare('DELETE FROM pj_ticket_links WHERE id = ?')->execute([$id]);
    pj_audit((int)$l['proyecto_id'], 'pj_ticket_links', $id, 'eliminar', 'ticket',
        (string)$l['ticket_tabla'] . '#' . (int)$l['ticket_id'] . ' · ' . (string)($l['titulo_cache'] ?? ''), null);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al desvincular el ticket: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Ticket «' . (string)($l['titulo_cache'] ?: ('#' . (int)$l['ticket_id'])) . '» desvinculado del proyecto.'];
