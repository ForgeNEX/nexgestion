<?php
/**
 * gobf_tes_save · Alta/edición de movimiento de tesorería (gob_tesoreria).
 * Tipo pago/cobro/depósito, estado previsto/realizado/vencido; un movimiento
 * REALIZADO exige fecha real (por defecto hoy) y uno previsto/vencido la
 * pierde. Obra y factura ligadas opcionales (validadas si llegan).
 * Validación → ['errors'=>…, 'old'=>$_POST]; éxito → flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_tesoreria.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? gob_fetch('gob_tesoreria', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'Movimiento no encontrado.', 'type' => 'error'];

$tipo      = (string)($_POST['tipo'] ?? 'cobro');
$concepto  = trim((string)($_POST['concepto'] ?? ''));
$importe   = gob_dec($_POST['importe'] ?? '');
$fPrevista = trim((string)($_POST['fecha_prevista'] ?? ''));
$fReal     = trim((string)($_POST['fecha_real'] ?? ''));
$estado    = (string)($_POST['estado'] ?? 'previsto');
$obraId    = (int)($_POST['obra_id'] ?? 0) ?: null;
$facId     = (int)($_POST['factura_id'] ?? 0) ?: null;

$errors = [];
if (!isset(gobf_tipos_tesoreria()[$tipo]))      $errors['tipo'] = 'Tipo no válido.';
if (!isset(gobf_estados_tesoreria()[$estado]))  $errors['estado'] = 'Estado no válido.';
if ($concepto === '')                         $errors['concepto'] = 'Indica el concepto del movimiento.';
if ($importe === null || $importe <= 0)       $errors['importe'] = 'El importe debe ser mayor que 0.';
if ($fPrevista === '' || !strtotime($fPrevista)) $errors['fecha_prevista'] = 'Fecha prevista no válida.';
if ($fReal !== '' && !strtotime($fReal))      $errors['fecha_real'] = 'Fecha real no válida.';
if ($obraId && !gob_fetch('gob_obras', $obraId))     $errors['obra_id'] = 'La obra seleccionada no existe.';
if ($facId && !gob_fetch('gob_facturas', $facId))    $errors['factura_id'] = 'La factura ligada no existe.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

// Coherencia estado ↔ fecha real
if ($estado === 'realizado') {
    $fReal = $fReal !== '' ? date('Y-m-d', strtotime($fReal)) : date('Y-m-d');
} else {
    $fReal = null;
}
$fPrevista = date('Y-m-d', strtotime($fPrevista));

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE gob_tesoreria SET tipo=?, concepto=?, importe=?, fecha_prevista=?, fecha_real=?, estado=?, obra_id=?, factura_id=? WHERE id=?')
            ->execute([$tipo, $concepto, $importe, $fPrevista, $fReal, $estado, $obraId, $facId, $id]);
        gob_audit('finanzas', 'gob_tesoreria', $id, 'editar');
        $msg = 'Movimiento actualizado.';
    } else {
        $pdo->prepare('INSERT INTO gob_tesoreria (tipo, concepto, importe, fecha_prevista, fecha_real, estado, obra_id, factura_id) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$tipo, $concepto, $importe, $fPrevista, $fReal, $estado, $obraId, $facId]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('finanzas', 'gob_tesoreria', $id, 'crear');
        $msg = gobf_tipos_tesoreria()[$tipo]['label'] . ' de ' . gob_money($importe) . ' registrado.';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el movimiento: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $msg, 'type' => 'success', 'id' => $id];
