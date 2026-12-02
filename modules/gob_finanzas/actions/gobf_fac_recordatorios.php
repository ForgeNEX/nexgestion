<?php
/**
 * gobf_fac_recordatorios · Botón "Enviar recordatorios de facturas vencidas"
 * (bajo demanda). Lista las facturas EMITIDAS pendientes de cobro con
 * vencimiento pasado y registra el envío del recordatorio (gob_factura_recordatorios:
 * factura_id, fecha, user_id). Este módulo no depende de crm_core.mail_runtime
 * (ver MAIL_AND_COMMUNICATIONS_CONTRACT.md): de momento solo REGISTRA el
 * recordatorio y confirma con toast — canal='registro'. Si en el futuro se
 * consume el runtime de correo del core, cambiar canal a 'email' aquí mismo.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$hoy = date('Y-m-d');
$st = $pdo->prepare("SELECT * FROM gob_facturas WHERE direccion='emitida' AND estado IN ('emitida','vencida') AND vencimiento IS NOT NULL AND vencimiento < ?");
$st->execute([$hoy]);
$facturas = $st->fetchAll(PDO::FETCH_ASSOC);

if (!$facturas) {
    return ['ok' => true, 'msg' => 'No hay facturas vencidas pendientes de cobro.', 'type' => 'success', 'n' => 0];
}

$userId = gob_current_user_id() ?: 1;
$ins = $pdo->prepare('INSERT INTO gob_factura_recordatorios (factura_id, user_id, canal) VALUES (?, ?, ?)');
$n = 0;
foreach ($facturas as $f) {
    try {
        $ins->execute([(int)$f['id'], $userId, 'registro']);
        $n++;
    } catch (Throwable $e) {
        // no interrumpir el lote por una fila
    }
}
gob_audit('finanzas', 'gob_facturas', 0, 'recordatorios_enviados', 'n_facturas', null, (string)$n);

return [
    'ok'  => true,
    'msg' => 'Recordatorio registrado para ' . $n . ' factura' . ($n === 1 ? '' : 's') . ' vencida' . ($n === 1 ? '' : 's') . '.',
    'type'=> 'success',
    'n'   => $n,
];
