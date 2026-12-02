<?php
/**
 * CORECONS · D2 CRM — Cambia el estado de una preventa
 * (pendiente/confirmada/cancelada) y lo refleja en el 360 del cliente.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_preventas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');

$pv = $id > 0 ? go_fetch('go_preventas', $id) : null;
if (!$pv) return ['ok' => false, 'msg' => 'La preventa no existe.', 'type' => 'error'];
if (!isset(go_estados_preventa()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $pdo->prepare("UPDATE go_preventas SET estado=? WHERE id=?")->execute([$estado, $id]);
    go_audit('crm', 'go_preventas', $id, 'estado', 'estado', $pv['estado'], $estado);
    $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                   VALUES ('cliente', ?, ?, 'nota', ?, ?, ?)")
        ->execute([(int)$pv['client_id'], (int)$pv['client_id'],
                   'Preventa ' . go_estados_preventa()[$estado]['label'],
                   'Señal de ' . go_money($pv['importe_senal']) . ' · ' . go_date_es($pv['fecha']), go_current_user_id()]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Preventa marcada como ' . go_estados_preventa()[$estado]['label'] . '.', 'type' => 'success'];
