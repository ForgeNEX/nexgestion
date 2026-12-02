<?php
/**
 * NEX Obras · gob_reservas — Alta/edición de PREVENTA (reserva con señal, gob_preventas).
 * Valida cliente + importe de señal > 0 + fecha. Retorno array JSON para el
 * modal de preventas.php.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_reservas_action_bootstrap(__FILE__, ['gobr_preventas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id      = (int)($_POST['id'] ?? 0);
$oppId   = (int)($_POST['oportunidad_id'] ?? 0) ?: null;
$cliente = (int)($_POST['client_id'] ?? 0);
$cond    = trim((string)($_POST['condiciones'] ?? '')) ?: null;
$importe = gob_dec($_POST['importe_senal'] ?? null);
$forma   = (string)($_POST['forma_pago'] ?? 'transferencia');
$estado  = (string)($_POST['estado'] ?? 'pendiente');
$fecha   = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');

$errors = [];
if ($cliente <= 0 || !gob_fetch('clients', $cliente)) $errors['client_id'] = 'Selecciona un cliente.';
if ($importe === null || $importe <= 0) $errors['importe_senal'] = 'Indica el importe de la señal (mayor que 0).';
if (!isset(gob_formas_pago()[$forma])) $forma = 'transferencia';
if (!isset(gobr_estados_preventa()[$estado])) $estado = 'pendiente';
// gob_oportunidades es de gob_seguimientos: sin el hermano, la reserva se guarda sin vínculo
if ($oppId !== null && (!gob_table_exists($pdo, 'gob_oportunidades') || !gob_fetch('gob_oportunidades', $oppId))) $oppId = null;
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $old = gob_fetch('gob_preventas', $id);
        if (!$old) return ['ok' => false, 'msg' => 'La preventa no existe.', 'type' => 'error'];
        $pdo->prepare("UPDATE gob_preventas SET oportunidad_id=?, client_id=?, condiciones=?, importe_senal=?, forma_pago=?, estado=?, fecha=? WHERE id=?")
            ->execute([$oppId, $cliente, $cond, $importe, $forma, $estado, $fecha, $id]);
        gob_audit('crm', 'gob_preventas', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO gob_preventas (oportunidad_id, client_id, condiciones, importe_senal, forma_pago, estado, fecha)
                       VALUES (?,?,?,?,?,?,?)")
            ->execute([$oppId, $cliente, $cond, $importe, $forma, $estado, $fecha]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('crm', 'gob_preventas', $id, 'crear');
        if (gob_table_exists($pdo, 'gob_interacciones')) { // timeline de gob_clientes360: apuntar solo si está
            $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                           VALUES ('cliente', ?, ?, 'nota', 'Preventa registrada', ?, ?)")
                ->execute([$cliente, $cliente, 'Señal de ' . gob_money($importe) . ' (' . gob_formas_pago()[$forma]['label'] . ') · ' . gob_date_es($fecha), gob_current_user_id()]);
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la preventa: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Preventa guardada.', 'type' => 'success', 'id' => $id];
