<?php
/**
 * NEX Obras · gob_reservas — Cambia el estado de una preventa
 * (pendiente/confirmada/cancelada) y lo refleja en el 360 del cliente.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_reservas_action_bootstrap(__FILE__, ['gobr_preventas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');

$pv = $id > 0 ? gob_fetch('gob_preventas', $id) : null;
if (!$pv) return ['ok' => false, 'msg' => 'La preventa no existe.', 'type' => 'error'];
if (!isset(gobr_estados_preventa()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $pdo->prepare("UPDATE gob_preventas SET estado=? WHERE id=?")->execute([$estado, $id]);
    gob_audit('crm', 'gob_preventas', $id, 'estado', 'estado', $pv['estado'], $estado);
    // Apunte en el timeline 360 (gob_interacciones es de gob_clientes360): sin él,
    // el cambio de estado se aplica igualmente y el flash avisa de lo omitido.
    if (gob_table_exists($pdo, 'gob_interacciones')) {
        $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('cliente', ?, ?, 'nota', ?, ?, ?)")
            ->execute([(int)$pv['client_id'], (int)$pv['client_id'],
                       'Preventa ' . gobr_estados_preventa()[$estado]['label'],
                       'Señal de ' . gob_money($pv['importe_senal']) . ' · ' . gob_date_es($pv['fecha']), gob_current_user_id()]);
    } else {
        $__gobrOmitido = ' (sin apunte en el timeline: instala Clientes 360°)';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Preventa marcada como ' . gobr_estados_preventa()[$estado]['label'] . '.' . ($__gobrOmitido ?? ''), 'type' => 'success'];
