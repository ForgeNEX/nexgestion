<?php
/**
 * gobf_contrato_save · Alta/edición de contrato de mantenimiento
 * (gob_contratos_mantenimiento): cliente, concepto, importe, periodicidad
 * (mensual/trimestral/anual), próxima fecha de emisión y flag `auto_generar`.
 *
 * `auto_generar` NO significa "cron": el core no ejecuta jobs de este módulo, así
 * que no hay ejecución programada. El flag marca qué contratos entran en el
 * procesado en lote bajo demanda («Generar todas las pendientes» →
 * gobf_contrato_generar_pendientes). La emisión contrato a contrato con
 * gobf_contrato_generar sigue disponible SIEMPRE, con o sin el flag.
 *
 * Admite además un modo "toggle" (POST id + auto_generar_toggle) para
 * activar/desactivar el flag desde el listado sin reenviar el formulario entero.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? gob_fetch('gob_contratos_mantenimiento', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'Contrato no encontrado.', 'type' => 'error'];

// ── Modo toggle: solo cambia auto_generar de un contrato existente ───────────
if (array_key_exists('auto_generar_toggle', $_POST)) {
    if (!$prev) return ['ok' => false, 'msg' => 'Contrato no encontrado.', 'type' => 'error'];
    $nuevo = !empty($_POST['auto_generar_toggle']) ? 1 : 0;
    try {
        $pdo->prepare('UPDATE gob_contratos_mantenimiento SET auto_generar=? WHERE id=?')->execute([$nuevo, $id]);
        gob_audit('finanzas', 'gob_contratos_mantenimiento', $id, 'editar', 'auto_generar', (string)(int)($prev['auto_generar'] ?? 0), (string)$nuevo);
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Error al cambiar la generación automática: ' . $e->getMessage(), 'type' => 'error'];
    }
    return ['ok' => true, 'type' => 'success', 'msg' => $nuevo
        ? 'Generación automática activada: el contrato entrará en «Generar todas las pendientes» al vencer el ciclo.'
        : 'Generación automática desactivada: el contrato solo se factura con el botón manual.'];
}

$clientId = (int)($_POST['client_id'] ?? 0);
$obraId   = (int)($_POST['obra_id'] ?? 0) ?: null;
$concepto = trim((string)($_POST['concepto'] ?? ''));
$importe  = gob_dec($_POST['importe'] ?? '');
$ivaPct   = (float)(gob_dec($_POST['iva_pct'] ?? '21') ?? 21);
$period   = (string)($_POST['periodicidad'] ?? 'mensual');
if (!isset(gobf_periodicidades_contrato()[$period])) $period = 'mensual';
$proxima  = trim((string)($_POST['proxima_fecha'] ?? '')) ?: date('Y-m-d');
// Los dos checkbox del modal viajan SIEMPRE con el formulario completo, así que
// su ausencia significa "desmarcado" y no "no tocar". (Antes `activo` conservaba
// el valor previo al no llegar, y desmarcar «Contrato activo» no desactivaba
// nada.) Solo se conserva el valor previo si el POST no trae el formulario del
// modal — se detecta por la presencia del campo `periodicidad`.
$formCompleto = array_key_exists('periodicidad', $_POST);
$activo   = $formCompleto
    ? (!empty($_POST['activo']) ? 1 : 0)
    : (!empty($_POST['activo']) ? 1 : ($id > 0 ? (int)($prev['activo'] ?? 1) : 1));
$autoGen  = $formCompleto
    ? (!empty($_POST['auto_generar']) ? 1 : 0)
    : ($id > 0 ? (int)($prev['auto_generar'] ?? 0) : 0);

$errors = [];
if (!$clientId || !gob_fetch('clients', $clientId)) $errors['client_id'] = 'Selecciona el cliente.';
if ($concepto === '') $errors['concepto'] = 'Indica el concepto del contrato.';
if ($importe === null || $importe <= 0) $errors['importe'] = 'El importe debe ser mayor que 0.';
if (!in_array($ivaPct, [10.0, 21.0], true)) $errors['iva_pct'] = 'IVA no válido (10% o 21%).';
if (!strtotime($proxima)) $errors['proxima_fecha'] = 'Fecha no válida.';
if ($obraId && !gob_fetch('gob_obras', $obraId)) $errors['obra_id'] = 'La obra seleccionada no existe.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

$proxima = date('Y-m-d', strtotime($proxima));

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE gob_contratos_mantenimiento SET client_id=?, obra_id=?, concepto=?, importe=?, iva_pct=?, periodicidad=?, proxima_fecha=?, activo=?, auto_generar=? WHERE id=?')
            ->execute([$clientId, $obraId, $concepto, $importe, $ivaPct, $period, $proxima, $activo, $autoGen, $id]);
        gob_audit('finanzas', 'gob_contratos_mantenimiento', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO gob_contratos_mantenimiento (client_id, obra_id, concepto, importe, iva_pct, periodicidad, proxima_fecha, activo, auto_generar) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$clientId, $obraId, $concepto, $importe, $ivaPct, $period, $proxima, $activo, $autoGen]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('finanzas', 'gob_contratos_mantenimiento', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el contrato: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Contrato de mantenimiento guardado.', 'type' => 'success'];
