<?php
/**
 * PROYECTOS · actions/ticket_link.php — Vincula un ticket del cliente (tabla
 * core detectada por pj_core_tickets) al proyecto. Valida que el ticket exista
 * REALMENTE entre los tickets del cliente, cachea su título en pj_ticket_links
 * y audita. Si el core no expone tickets → error claro, nunca fatal.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.editar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$pid      = (int)($_POST['proyecto_id'] ?? 0);
$ticketId = (int)($_POST['ticket_id'] ?? 0);

$p = pj_fetch('pj_proyectos', $pid);
if (!$p) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}
if ($ticketId <= 0) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Indica el ticket que quieres vincular.'];
}
if (pj_core_table_detect(['tickets', 'crm_tickets', 'support_tickets', 'core_tickets']) === null) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'El CRM no expone el módulo de Tickets: no es posible vincular tickets en este entorno.'];
}

$clientId = (int)($p['client_id'] ?? 0);
$tickets  = pj_core_tickets($clientId);
$ticket   = null;
foreach ($tickets as $t) {
    if ((int)$t['id'] === $ticketId) { $ticket = $t; break; }
}
if ($ticket === null) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'El ticket #' . $ticketId . ' no pertenece al cliente de este proyecto (o ya no existe).'];
}

try {
    // ¿Ya vinculado? (UNIQUE proyecto_id + tabla + ticket)
    $st = $pdo->prepare('SELECT id FROM pj_ticket_links WHERE proyecto_id = ? AND ticket_tabla = ? AND ticket_id = ?');
    $st->execute([$pid, $ticket['tabla'], $ticketId]);
    if ($st->fetchColumn()) {
        return ['ok' => false, 'type' => 'error', 'msg' => 'Ese ticket ya está vinculado a este proyecto.'];
    }
    $titulo = trim((string)$ticket['titulo']) !== '' ? (string)$ticket['titulo'] : ('Ticket #' . $ticketId);
    $pdo->prepare('INSERT INTO pj_ticket_links (proyecto_id, ticket_tabla, ticket_id, titulo_cache, created_at) VALUES (?,?,?,?,?)')
        ->execute([$pid, $ticket['tabla'], $ticketId, $titulo, date('Y-m-d H:i:s')]);
    $linkId = (int)$pdo->lastInsertId();
    pj_audit($pid, 'pj_ticket_links', $linkId, 'crear', 'ticket', null, $ticket['tabla'] . '#' . $ticketId . ' · ' . $titulo);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al vincular el ticket: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Ticket «' . $titulo . '» vinculado al proyecto.'];
