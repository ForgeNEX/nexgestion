<?php
/**
 * CORECONS · D2 CRM — Alta/edición de PREVENTA (reserva con señal, go_preventas).
 * Valida cliente + importe de señal > 0 + fecha. Retorno array JSON para el
 * modal de preventas.php.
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

$id      = (int)($_POST['id'] ?? 0);
$oppId   = (int)($_POST['oportunidad_id'] ?? 0) ?: null;
$cliente = (int)($_POST['client_id'] ?? 0);
$cond    = trim((string)($_POST['condiciones'] ?? '')) ?: null;
$importe = go_dec($_POST['importe_senal'] ?? null);
$forma   = (string)($_POST['forma_pago'] ?? 'transferencia');
$estado  = (string)($_POST['estado'] ?? 'pendiente');
$fecha   = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');

$errors = [];
if ($cliente <= 0 || !go_fetch('clients', $cliente)) $errors['client_id'] = 'Selecciona un cliente.';
if ($importe === null || $importe <= 0) $errors['importe_senal'] = 'Indica el importe de la señal (mayor que 0).';
if (!isset(go_formas_pago()[$forma])) $forma = 'transferencia';
if (!isset(go_estados_preventa()[$estado])) $estado = 'pendiente';
if ($oppId !== null && !go_fetch('go_oportunidades', $oppId)) $oppId = null;
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $old = go_fetch('go_preventas', $id);
        if (!$old) return ['ok' => false, 'msg' => 'La preventa no existe.', 'type' => 'error'];
        $pdo->prepare("UPDATE go_preventas SET oportunidad_id=?, client_id=?, condiciones=?, importe_senal=?, forma_pago=?, estado=?, fecha=? WHERE id=?")
            ->execute([$oppId, $cliente, $cond, $importe, $forma, $estado, $fecha, $id]);
        go_audit('crm', 'go_preventas', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO go_preventas (oportunidad_id, client_id, condiciones, importe_senal, forma_pago, estado, fecha)
                       VALUES (?,?,?,?,?,?,?)")
            ->execute([$oppId, $cliente, $cond, $importe, $forma, $estado, $fecha]);
        $id = (int)$pdo->lastInsertId();
        go_audit('crm', 'go_preventas', $id, 'crear');
        $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('cliente', ?, ?, 'nota', 'Preventa registrada', ?, ?)")
            ->execute([$cliente, $cliente, 'Señal de ' . go_money($importe) . ' (' . go_formas_pago()[$forma]['label'] . ') · ' . go_date_es($fecha), go_current_user_id()]);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la preventa: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Preventa guardada.', 'type' => 'success', 'id' => $id];
