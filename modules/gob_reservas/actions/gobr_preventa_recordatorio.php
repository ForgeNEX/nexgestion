<?php
/**
 * NEX Obras · gob_reservas — Registra el envío BAJO DEMANDA (nunca automático)
 * de un recordatorio de cobro de señal para una preventa pendiente. La suite
 * no tiene aquí una capa de email/SMS propia cableada (ver
 * MAIL_AND_COMMUNICATIONS_CONTRACT.md: el runtime de comunicaciones es del
 * core / crm_core.mail_runtime, no algo que este módulo deba montar en
 * paralelo), así que esta acción es el REGISTRO/AUDITORÍA del envío —
 * fecha + quién lo pulsó — en gob_preventa_recordatorios, más un apunte en
 * el timeline 360 del cliente si Clientes 360° está instalado. Si en el
 * futuro se cablea crm_core.mail_runtime, esta acción es el punto único
 * donde enchufar el envío real sin tocar la vista.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_reservas_action_bootstrap(__FILE__, ['gobr_preventas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$pv = $id > 0 ? gob_fetch('gob_preventas', $id) : null;
if (!$pv) return ['ok' => false, 'msg' => 'La preventa no existe.', 'type' => 'error'];
if ($pv['estado'] !== 'pendiente') {
    return ['ok' => false, 'msg' => 'Solo tiene sentido recordar el cobro de reservas pendientes.', 'type' => 'error'];
}

$cli = gob_fetch('clients', (int)$pv['client_id']) ?? [];

try {
    $pdo->prepare("INSERT INTO gob_preventa_recordatorios (preventa_id, user_id, created_at) VALUES (?,?,?)")
        ->execute([$id, gob_current_user_id(), date('Y-m-d H:i:s')]);
    gob_audit('crm', 'gob_preventas', $id, 'recordatorio_cobro');

    // Apunte en el timeline 360 (gob_interacciones es de gob_clientes360): sin él,
    // el registro se guarda igual y el flash avisa de lo omitido.
    if (gob_table_exists($pdo, 'gob_interacciones')) {
        $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('cliente', ?, ?, 'nota', 'Recordatorio de cobro de señal', ?, ?)")
            ->execute([(int)$pv['client_id'], (int)$pv['client_id'],
                       'Señal pendiente de ' . gob_money($pv['importe_senal']) . ' · reserva del ' . gob_date_es($pv['fecha']),
                       gob_current_user_id()]);
    } else {
        $__gobrOmitido = ' (sin apunte en el timeline: instala Clientes 360°)';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al registrar el recordatorio: ' . $e->getMessage(), 'type' => 'error'];
}

return [
    'ok' => true,
    'msg' => 'Recordatorio de cobro registrado para ' . (string)($cli['name'] ?? 'el cliente')
        . '. La suite no tiene todavía un proveedor de email/SMS conectado: queda anotado como gestión realizada.' . ($__gobrOmitido ?? ''),
    'type' => 'success',
];
