<?php
/**
 * gobf_contrato_generar · "Generar factura del ciclo" de UN contrato de
 * mantenimiento: el usuario confirma explícitamente (gobConfirm en el cliente) y
 * se emite UNA factura EMITIDA (numeración FAC-… automática, base = importe del
 * contrato) avanzando `proxima_fecha` según la periodicidad.
 *
 * Este botón manual está SIEMPRE disponible, tenga el contrato activada o no la
 * generación automática (`auto_generar`) — el flag solo decide si además entra
 * en el procesado en lote de gobf_contrato_generar_pendientes. No hay cron.
 *
 * La emisión en sí vive en gobf_contrato_emitir_ciclo() (lib.php), compartida
 * con el procesado en lote para que la lógica no se duplique.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$id  = (int)($_POST['id'] ?? 0);
$res = gobf_contrato_emitir_ciclo($pdo, $id);

return ['ok' => $res['ok'], 'msg' => $res['msg'], 'type' => $res['ok'] ? 'success' : 'error'];
