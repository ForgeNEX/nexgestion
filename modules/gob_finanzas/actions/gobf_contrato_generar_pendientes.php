<?php
/**
 * gobf_contrato_generar_pendientes · Procesa en lote los contratos de
 * mantenimiento ACTIVOS con `auto_generar = 1` cuyo ciclo ya venció
 * (`proxima_fecha <= hoy`): emite la factura de cada ciclo pendiente.
 *
 * POR QUÉ ES BAJO DEMANDA Y NO UN CRON: el módulo tiene includes/jobs.php
 * (gobf_run_daily_jobs) pero NINGÚN punto del core lo invoca — no existe un
 * mecanismo fiable de ejecución programada para módulos externos de la suite.
 * Inventar un cron aquí crearía facturas fantasma o, peor, ninguna. Así que la
 * "automatización" es: el flag decide QUÉ contratos entran, y el usuario decide
 * CUÁNDO se emiten con este botón. Si algún día el core llama a los jobs
 * diarios, gobf_job_contratos_auto() (includes/jobs.php) ya reutiliza esta misma
 * cola y la generación pasará a ser realmente desatendida sin tocar nada más.
 *
 * Un contrato que falle (cliente borrado, error SQL) NO aborta el lote: se
 * cuenta como fallido y el resto se emite igual.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$pendientes = gobf_contratos_auto_pendientes($pdo);
if (!$pendientes) {
    return ['ok' => true, 'type' => 'info', 'msg' => 'No hay contratos con generación automática y ciclo vencido.', 'generadas' => 0];
}

$okN = 0; $fallos = [];
$numeros = [];
foreach ($pendientes as $c) {
    $res = gobf_contrato_emitir_ciclo($pdo, (int)$c['id']);
    if ($res['ok']) { $okN++; $numeros[] = $res['numero']; }
    else { $fallos[] = $c['concepto'] . ': ' . $res['msg']; }
}

$msg = $okN . ' factura(s) de ciclo emitida(s)' . ($numeros ? ' (' . implode(', ', array_slice($numeros, 0, 5)) . (count($numeros) > 5 ? '…' : '') . ')' : '') . '.';
if ($fallos) $msg .= ' ' . count($fallos) . ' contrato(s) no se pudieron facturar: ' . implode(' · ', array_slice($fallos, 0, 3));

return [
    'ok' => true,
    'type' => $fallos ? 'warning' : 'success',
    'msg' => $msg,
    'generadas' => $okN,
    'fallidas' => count($fallos),
];
