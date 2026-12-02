<?php
/**
 * Grupo Huerta · D2 CRM — Campaña de REACTIVACIÓN de un cliente inactivo (>180 días
 * sin interacción): crea una interacción tipo 'campana' en su 360 y notifica al
 * usuario que la lanza.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_cliente_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$id  = (int)($_POST['id'] ?? $_POST['client_id'] ?? 0);
$cli = $id > 0 ? hue_fetch('clients', $id) : null;
if (!$cli) return ['ok' => false, 'msg' => 'El cliente no existe.', 'type' => 'error'];

// Última interacción real para dejar constancia honesta en la campaña
$st = $pdo->prepare("SELECT MAX(created_at) FROM hue_interacciones WHERE client_id=?");
$st->execute([$id]);
$ultima = $st->fetchColumn() ?: null;
$dias   = $ultima ? (int)floor((time() - (strtotime((string)$ultima) ?: time())) / 86400) : null;

try {
    $pdo->prepare("INSERT INTO hue_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                   VALUES ('cliente', ?, ?, 'campana', 'Campaña de reactivación lanzada', ?, ?)")
        ->execute([$id, $id,
                   $dias !== null
                       ? 'Cliente sin interacción desde hace ' . $dias . ' días (última: ' . hue_date_es($ultima) . ').'
                       : 'Cliente sin ninguna interacción registrada.',
                   hue_current_user_id()]);
    hue_audit('crm', 'clients', $id, 'reactivar');

    // Destinatario: el usuario que lanza la campaña (ya no hay leads/agentes comerciales)
    $agente = hue_current_user_id();
    hue_notify($agente, 'crm', 'Campaña de reactivación',
        'Cliente «' . $cli['name'] . '» marcado para reactivación' . ($dias !== null ? ' (' . $dias . ' días inactivo)' : '') . '.',
        'router.php?view=hue_cliente_detalle&id=' . $id);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al lanzar la campaña: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Campaña de reactivación registrada en la ficha del cliente.', 'type' => 'success'];
