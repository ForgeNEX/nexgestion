<?php
/**
 * cert_facturar · Marca una certificación como FACTURADA (o lo deshace).
 *
 * Grupo Huerta NO factura desde el módulo: la factura se emite en la
 * facturación del CORE (hue_core_facturacion_url()). Esta acción solo registra
 * que ya se emitió allí:
 *  - estado 'facturada', nº de la factura del core (factura_ref, opcional) y
 *    fecha (facturada_at);
 *  - si crear_cobro=1 (por defecto) registra el COBRO PREVISTO en tesorería
 *    (cliente, obra, certificación, nº de factura), por el total con el IVA
 *    indicado (hue_iva_def si no llega) y vencimiento indicado (+30 días).
 * modo=deshacer → vuelve a 'emitida' y retira su cobro previsto si aún no se
 * ha cobrado. Devuelve flash array.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_certificaciones.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$cert = $id > 0 ? hue_fetch('hue_certificaciones', $id) : null;
if (!$cert) return ['ok' => false, 'msg' => 'Certificación no encontrada.', 'type' => 'error'];
$obra = hue_fetch('hue_obras', (int)$cert['obra_id']);
if (!$obra) return ['ok' => false, 'msg' => 'La obra de la certificación no existe.', 'type' => 'error'];

// ── Deshacer: volver a 'emitida' ────────────────────────────────────────────
if ((string)($_POST['modo'] ?? '') === 'deshacer') {
    if ($cert['estado'] !== 'facturada') {
        return ['ok' => false, 'msg' => 'La certificación ' . $cert['numero'] . ' no está marcada como facturada.', 'type' => 'error'];
    }
    $st = $pdo->prepare("SELECT COUNT(*) FROM hue_tesoreria WHERE certificacion_id = ? AND estado = 'realizado'");
    $st->execute([$id]);
    if ((int)$st->fetchColumn() > 0) {
        return ['ok' => false, 'msg' => 'La certificación ya tiene cobros realizados: no se puede desmarcar.', 'type' => 'error'];
    }
    try {
        $pdo->prepare("DELETE FROM hue_tesoreria WHERE certificacion_id = ? AND estado IN ('previsto','vencido')")->execute([$id]);
        $pdo->prepare("UPDATE hue_certificaciones SET estado = 'emitida', factura_ref = NULL, facturada_at = NULL WHERE id = ?")->execute([$id]);
        hue_audit('finanzas', 'hue_certificaciones', $id, 'desfacturar', 'estado', 'facturada', 'emitida');
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Error al desmarcar: ' . $e->getMessage(), 'type' => 'error'];
    }
    return ['ok' => true, 'msg' => 'Certificación ' . $cert['numero'] . ' vuelve a pendiente de facturar.', 'type' => 'success'];
}

// ── Marcar facturada ────────────────────────────────────────────────────────
if ($cert['estado'] === 'facturada') {
    return ['ok' => false, 'msg' => 'La certificación ' . $cert['numero'] . ' ya está marcada como facturada.', 'type' => 'error'];
}
$base = round((float)$cert['importe'], 2);
if ($base <= 0) return ['ok' => false, 'msg' => 'La certificación no tiene valor: nada que facturar.', 'type' => 'error'];

$ref    = trim((string)($_POST['factura_ref'] ?? ''));
$ref    = $ref !== '' ? substr($ref, 0, 60) : null;
$fecha  = trim((string)($_POST['fecha'] ?? ''));
$vence  = trim((string)($_POST['vencimiento'] ?? ''));
$ivaRaw = $_POST['iva_pct'] ?? '';
$ivaPct = $ivaRaw === '' ? (float)hue_setting_get('hue_iva_def', 21) : (float)hue_dec($ivaRaw);
$cobro  = (string)($_POST['crear_cobro'] ?? '1') === '1';

$errors = [];
if ($fecha !== '' && !strtotime($fecha)) $errors['fecha'] = 'Fecha no válida.';
if ($vence !== '' && !strtotime($vence)) $errors['vencimiento'] = 'Vencimiento no válido.';
if ($ivaPct < 0 || $ivaPct > 30)         $errors['iva_pct'] = 'IVA no válido (0–30 %).';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

$fecha = $fecha !== '' ? date('Y-m-d', strtotime($fecha)) : date('Y-m-d');
$vence = $vence !== '' ? date('Y-m-d', strtotime($vence)) : date('Y-m-d', strtotime($fecha . ' +30 days'));
$total = round($base * (1 + $ivaPct / 100), 2);

try {
    $pdo->beginTransaction();
    $pdo->prepare("UPDATE hue_certificaciones SET estado = 'facturada', factura_ref = ?, facturada_at = ? WHERE id = ?")
        ->execute([$ref, $fecha, $id]);
    if ($cobro) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM hue_tesoreria WHERE certificacion_id = ?');
        $st->execute([$id]);
        if ((int)$st->fetchColumn() === 0) {
            $pdo->prepare("INSERT INTO hue_tesoreria (tipo, concepto, importe, fecha_prevista, estado, obra_id, client_id, certificacion_id, factura_ref)
                           VALUES ('cobro', ?, ?, ?, 'previsto', ?, ?, ?, ?)")
                ->execute(['Cobro ' . $cert['numero'] . ' · ' . $cert['fase'] . ($ref ? ' (fact. ' . $ref . ')' : ''),
                           $total, $vence, (int)$obra['id'], (int)$obra['client_id'], $id, $ref]);
        }
    }
    $pdo->commit();
    hue_audit('finanzas', 'hue_certificaciones', $id, 'facturar', 'estado', 'emitida', 'facturada');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al marcar la certificación: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'type' => 'success',
        'msg' => 'Certificación ' . $cert['numero'] . ' marcada como facturada' . ($ref ? ' (factura ' . $ref . ')' : '')
               . ($cobro ? '; cobro previsto de ' . hue_money($total) . ' para el ' . hue_date_es($vence) . '.' : '.')];
