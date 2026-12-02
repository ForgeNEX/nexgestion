<?php
/**
 * tes_save · Alta/edición de movimiento de tesorería (go_tesoreria).
 * Tipo pago/cobro/depósito, estado previsto/realizado/vencido; un movimiento
 * REALIZADO exige fecha real (por defecto hoy) y uno previsto/vencido la
 * pierde. Obra y factura ligadas opcionales (validadas si llegan).
 * Validación → ['errors'=>…, 'old'=>$_POST]; éxito → flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_tesoreria.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? go_fetch('go_tesoreria', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'Movimiento no encontrado.', 'type' => 'error'];

$tipo      = (string)($_POST['tipo'] ?? 'cobro');
$concepto  = trim((string)($_POST['concepto'] ?? ''));
$importe   = go_dec($_POST['importe'] ?? '');
$fPrevista = trim((string)($_POST['fecha_prevista'] ?? ''));
$fReal     = trim((string)($_POST['fecha_real'] ?? ''));
$estado    = (string)($_POST['estado'] ?? 'previsto');
$obraId    = (int)($_POST['obra_id'] ?? 0) ?: null;
$facId     = (int)($_POST['factura_id'] ?? 0) ?: null;

$errors = [];
if (!isset(go_tipos_tesoreria()[$tipo]))      $errors['tipo'] = 'Tipo no válido.';
if (!isset(go_estados_tesoreria()[$estado]))  $errors['estado'] = 'Estado no válido.';
if ($concepto === '')                         $errors['concepto'] = 'Indica el concepto del movimiento.';
if ($importe === null || $importe <= 0)       $errors['importe'] = 'El importe debe ser mayor que 0.';
if ($fPrevista === '' || !strtotime($fPrevista)) $errors['fecha_prevista'] = 'Fecha prevista no válida.';
if ($fReal !== '' && !strtotime($fReal))      $errors['fecha_real'] = 'Fecha real no válida.';
if ($obraId && !go_fetch('go_obras', $obraId))     $errors['obra_id'] = 'La obra seleccionada no existe.';
if ($facId && !go_fetch('go_facturas', $facId))    $errors['factura_id'] = 'La factura ligada no existe.';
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
        $pdo->prepare('UPDATE go_tesoreria SET tipo=?, concepto=?, importe=?, fecha_prevista=?, fecha_real=?, estado=?, obra_id=?, factura_id=? WHERE id=?')
            ->execute([$tipo, $concepto, $importe, $fPrevista, $fReal, $estado, $obraId, $facId, $id]);
        go_audit('finanzas', 'go_tesoreria', $id, 'editar');
        $msg = 'Movimiento actualizado.';
    } else {
        $pdo->prepare('INSERT INTO go_tesoreria (tipo, concepto, importe, fecha_prevista, fecha_real, estado, obra_id, factura_id) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$tipo, $concepto, $importe, $fPrevista, $fReal, $estado, $obraId, $facId]);
        $id = (int)$pdo->lastInsertId();
        go_audit('finanzas', 'go_tesoreria', $id, 'crear');
        $msg = go_tipos_tesoreria()[$tipo]['label'] . ' de ' . go_money($importe) . ' registrado.';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el movimiento: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $msg, 'type' => 'success', 'id' => $id];
