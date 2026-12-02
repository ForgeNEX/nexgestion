<?php
/**
 * tes_save · Alta/edición de movimiento de tesorería (hue_tesoreria).
 * Tipo pago/cobro/depósito, estado previsto/realizado/vencido; un movimiento
 * REALIZADO exige fecha real (por defecto hoy) y uno previsto/vencido la
 * pierde. Cliente, obra, certificación, factura de proveedor ligada y nº de
 * factura del core opcionales (validados si llegan). Si llega una
 * certificación sin obra/cliente, se heredan de ella.
 * Validación → ['errors'=>…, 'old'=>$_POST]; éxito → flash array.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_tesoreria.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? hue_fetch('hue_tesoreria', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'Movimiento no encontrado.', 'type' => 'error'];

$tipo      = (string)($_POST['tipo'] ?? 'cobro');
$concepto  = trim((string)($_POST['concepto'] ?? ''));
$importe   = hue_dec($_POST['importe'] ?? '');
$fPrevista = trim((string)($_POST['fecha_prevista'] ?? ''));
$fReal     = trim((string)($_POST['fecha_real'] ?? ''));
$estado    = (string)($_POST['estado'] ?? 'previsto');
$obraId    = (int)($_POST['obra_id'] ?? 0) ?: null;
$facId     = (int)($_POST['factura_id'] ?? 0) ?: null;
$cliId     = (int)($_POST['client_id'] ?? 0) ?: null;
$certId    = (int)($_POST['certificacion_id'] ?? 0) ?: null;
$facRef    = trim((string)($_POST['factura_ref'] ?? ''));
$facRef    = $facRef !== '' ? substr($facRef, 0, 60) : null;

$errors = [];
if (!isset(hue_tipos_tesoreria()[$tipo]))      $errors['tipo'] = 'Tipo no válido.';
if (!isset(hue_estados_tesoreria()[$estado]))  $errors['estado'] = 'Estado no válido.';
if ($concepto === '')                         $errors['concepto'] = 'Indica el concepto del movimiento.';
if ($importe === null || $importe <= 0)       $errors['importe'] = 'El importe debe ser mayor que 0.';
if ($fPrevista === '' || !strtotime($fPrevista)) $errors['fecha_prevista'] = 'Fecha prevista no válida.';
if ($fReal !== '' && !strtotime($fReal))      $errors['fecha_real'] = 'Fecha real no válida.';
if ($obraId && !hue_fetch('hue_obras', $obraId))     $errors['obra_id'] = 'La obra seleccionada no existe.';
if ($facId && !hue_fetch('hue_facturas', $facId))    $errors['factura_id'] = 'La factura ligada no existe.';
if ($cliId && !hue_fetch('clients', $cliId))         $errors['client_id'] = 'El cliente seleccionado no existe.';
$cert = $certId ? hue_fetch('hue_certificaciones', $certId) : null;
if ($certId && !$cert)                               $errors['certificacion_id'] = 'La certificación seleccionada no existe.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

// Una certificación aporta su obra, su cliente y su nº de factura del core
if ($cert) {
    $obraId = $obraId ?: (int)$cert['obra_id'];
    if (!$cliId) { $ob = hue_fetch('hue_obras', (int)$cert['obra_id']); $cliId = $ob ? ((int)$ob['client_id'] ?: null) : null; }
    if ($facRef === null && !empty($cert['factura_ref'])) $facRef = (string)$cert['factura_ref'];
}

// Coherencia estado ↔ fecha real
if ($estado === 'realizado') {
    $fReal = $fReal !== '' ? date('Y-m-d', strtotime($fReal)) : date('Y-m-d');
} else {
    $fReal = null;
}
$fPrevista = date('Y-m-d', strtotime($fPrevista));

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE hue_tesoreria SET tipo=?, concepto=?, importe=?, fecha_prevista=?, fecha_real=?, estado=?, obra_id=?, factura_id=?, client_id=?, certificacion_id=?, factura_ref=? WHERE id=?')
            ->execute([$tipo, $concepto, $importe, $fPrevista, $fReal, $estado, $obraId, $facId, $cliId, $certId, $facRef, $id]);
        hue_audit('finanzas', 'hue_tesoreria', $id, 'editar');
        $msg = 'Movimiento actualizado.';
    } else {
        $pdo->prepare('INSERT INTO hue_tesoreria (tipo, concepto, importe, fecha_prevista, fecha_real, estado, obra_id, factura_id, client_id, certificacion_id, factura_ref) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$tipo, $concepto, $importe, $fPrevista, $fReal, $estado, $obraId, $facId, $cliId, $certId, $facRef]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('finanzas', 'hue_tesoreria', $id, 'crear');
        $msg = hue_tipos_tesoreria()[$tipo]['label'] . ' de ' . hue_money($importe) . ' registrado.';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el movimiento: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $msg, 'type' => 'success', 'id' => $id];
