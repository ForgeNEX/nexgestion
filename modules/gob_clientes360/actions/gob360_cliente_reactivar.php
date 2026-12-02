<?php
/**
 * NEX Obras · gob_clientes360 — Campaña de REACTIVACIÓN de un cliente inactivo
 * (>180 días sin interacción): crea una interacción tipo 'campana' en su 360 y
 * notifica al agente (el del último lead del cliente SI gob_seguimientos está
 * instalado; si no, el usuario actual).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_clientes360_action_bootstrap(__FILE__, ['gobcl_cliente_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? $_POST['client_id'] ?? 0);
$cli = $id > 0 ? gob_fetch('clients', $id) : null;
if (!$cli) return ['ok' => false, 'msg' => 'El cliente no existe.', 'type' => 'error'];

// Última interacción real para dejar constancia honesta en la campaña
$st = $pdo->prepare("SELECT MAX(created_at) FROM gob_interacciones WHERE client_id=?");
$st->execute([$id]);
$ultima = $st->fetchColumn() ?: null;
$dias   = $ultima ? (int)floor((time() - (strtotime((string)$ultima) ?: time())) / 86400) : null;

try {
    $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                   VALUES ('cliente', ?, ?, 'campana', 'Campaña de reactivación lanzada', ?, ?)")
        ->execute([$id, $id,
                   $dias !== null
                       ? 'Cliente sin interacción desde hace ' . $dias . ' días (última: ' . gob_date_es($ultima) . ').'
                       : 'Cliente sin ninguna interacción registrada.',
                   gob_current_user_id()]);
    gob_audit('crm', 'clients', $id, 'reactivar');

    // Agente destinatario: el del último lead asociado (tabla ajena de
    // gob_seguimientos → probe + degradación al usuario actual)
    $agente = 0;
    if (gob_table_exists($pdo, 'gob_leads')) {
        try {
            $st = $pdo->prepare("SELECT agente_id FROM gob_leads WHERE client_id=? AND agente_id IS NOT NULL ORDER BY id DESC LIMIT 1");
            $st->execute([$id]);
            $agente = (int)$st->fetchColumn();
        } catch (Throwable $e) { $agente = 0; }
    }
    if ($agente <= 0) $agente = (int)gob_current_user_id();
    gob_notify($agente, 'crm', 'Campaña de reactivación',
        'Cliente «' . $cli['name'] . '» marcado para reactivación' . ($dias !== null ? ' (' . $dias . ' días inactivo)' : '') . '.',
        'router.php?view=gobcl_cliente_detalle&id=' . $id);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al lanzar la campaña: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Campaña de reactivación registrada y agente notificado.', 'type' => 'success'];
