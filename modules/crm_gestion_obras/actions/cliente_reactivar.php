<?php
/**
 * CORECONS · D2 CRM — Campaña de REACTIVACIÓN de un cliente inactivo (>180 días
 * sin interacción): crea una interacción tipo 'campana' en su 360 y notifica al
 * agente (el del último lead del cliente, o el usuario actual).
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_cliente_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$id  = (int)($_POST['id'] ?? $_POST['client_id'] ?? 0);
$cli = $id > 0 ? go_fetch('clients', $id) : null;
if (!$cli) return ['ok' => false, 'msg' => 'El cliente no existe.', 'type' => 'error'];

// Última interacción real para dejar constancia honesta en la campaña
$st = $pdo->prepare("SELECT MAX(created_at) FROM go_interacciones WHERE client_id=?");
$st->execute([$id]);
$ultima = $st->fetchColumn() ?: null;
$dias   = $ultima ? (int)floor((time() - (strtotime((string)$ultima) ?: time())) / 86400) : null;

try {
    $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                   VALUES ('cliente', ?, ?, 'campana', 'Campaña de reactivación lanzada', ?, ?)")
        ->execute([$id, $id,
                   $dias !== null
                       ? 'Cliente sin interacción desde hace ' . $dias . ' días (última: ' . go_date_es($ultima) . ').'
                       : 'Cliente sin ninguna interacción registrada.',
                   go_current_user_id()]);
    go_audit('crm', 'clients', $id, 'reactivar');

    // Agente destinatario: el del último lead asociado al cliente, si existe
    $st = $pdo->prepare("SELECT agente_id FROM go_leads WHERE client_id=? AND agente_id IS NOT NULL ORDER BY id DESC LIMIT 1");
    $st->execute([$id]);
    $agente = (int)($st->fetchColumn() ?: go_current_user_id());
    go_notify($agente, 'crm', 'Campaña de reactivación',
        'Cliente «' . $cli['name'] . '» marcado para reactivación' . ($dias !== null ? ' (' . $dias . ' días inactivo)' : '') . '.',
        'router.php?view=obras_cliente_detalle&id=' . $id);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al lanzar la campaña: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Campaña de reactivación registrada y agente notificado.', 'type' => 'success'];
