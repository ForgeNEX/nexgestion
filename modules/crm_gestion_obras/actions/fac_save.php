<?php
/**
 * fac_save · Alta/edición de factura (go_facturas) desde factura_form.
 *  - EMITIDA: cliente obligatorio; en alta la numeración es automática (FAC-…).
 *  - RECIBIDA: proveedor y nº de factura del proveedor obligatorios; pedido
 *    ligado y condición de pago opcionales.
 *  - iva/total SIEMPRE recalculados en servidor (base × iva_pct), aunque el
 *    formulario los muestre en vivo.
 * Facturas pagadas/rectificadas no se editan. Éxito → HX-Redirect al listado;
 * errores de validación → ['errors'=>…, 'old'=>$_POST].
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_facturas.editar', 'obras_factura_form.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? go_fetch('go_facturas', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
if ($prev && in_array($prev['estado'], ['pagada', 'rectificada'], true)) {
    return ['ok' => false, 'msg' => 'Una factura ' . $prev['estado'] . ' no se puede editar.', 'type' => 'error'];
}

$dir = (string)($_POST['direccion'] ?? ($prev['direccion'] ?? 'emitida'));
if (!isset(go_direcciones_factura()[$dir])) $dir = 'emitida';
if ($prev) $dir = (string)$prev['direccion'];   // la dirección no cambia al editar

$clientId   = (int)($_POST['client_id'] ?? 0) ?: null;
$provId     = (int)($_POST['proveedor_id'] ?? 0) ?: null;
$obraId     = (int)($_POST['obra_id'] ?? 0) ?: null;
$pedidoId   = (int)($_POST['pedido_id'] ?? 0) ?: null;
$numeroProv = trim((string)($_POST['numero'] ?? ''));
$concepto   = trim((string)($_POST['concepto'] ?? ''));
$base       = go_dec($_POST['base'] ?? '');
$ivaPct     = (float)(go_dec($_POST['iva_pct'] ?? '21') ?? 21);
$formaPago  = (string)($_POST['forma_pago'] ?? 'transferencia');
if (!isset(go_formas_pago()[$formaPago])) $formaPago = 'transferencia';
$condPago   = (string)($_POST['condicion_pago'] ?? '');
if (!isset(go_condiciones_pago()[$condPago])) $condPago = null;
$fecha      = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$vence      = trim((string)($_POST['vencimiento'] ?? '')) ?: null;

$errors = [];
if ($dir === 'emitida') {
    if (!$clientId || !go_fetch('clients', $clientId)) $errors['client_id'] = 'Selecciona el cliente.';
    $provId = null; $pedidoId = null; $condPago = null;
} else {
    if (!$provId || !go_fetch('go_proveedores', $provId)) $errors['proveedor_id'] = 'Selecciona el proveedor.';
    if ($numeroProv === '') $errors['numero'] = 'Indica el nº de factura del proveedor.';
    if ($pedidoId && !go_fetch('go_pedidos', $pedidoId)) $errors['pedido_id'] = 'El pedido ligado no existe.';
    $clientId = null;
}
if ($concepto === '')                       $errors['concepto'] = 'Indica el concepto.';
if ($base === null || $base <= 0)           $errors['base'] = 'La base imponible debe ser mayor que 0.';
if (!in_array($ivaPct, [10.0, 21.0], true)) $errors['iva_pct'] = 'IVA no válido (10% o 21%).';
if (!strtotime($fecha))                     $errors['fecha'] = 'Fecha no válida.';
if ($vence !== null && (!strtotime($vence) || $vence < $fecha)) $errors['vencimiento'] = 'El vencimiento debe ser posterior a la fecha de factura.';
if ($obraId && !go_fetch('go_obras', $obraId)) $errors['obra_id'] = 'La obra seleccionada no existe.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

$iva   = round($base * $ivaPct / 100, 2);
$total = round($base + $iva, 2);
$fecha = date('Y-m-d', strtotime($fecha));
$vence = $vence ? date('Y-m-d', strtotime($vence)) : null;

try {
    if ($id > 0) {
        // El nº emitido (FAC-…) no se toca; el de proveedor sí es editable.
        $numero = $dir === 'recibida' ? $numeroProv : (string)$prev['numero'];
        $pdo->prepare('UPDATE go_facturas SET numero=?, client_id=?, proveedor_id=?, obra_id=?, pedido_id=?, concepto=?, base=?, iva_pct=?, iva=?, total=?, forma_pago=?, condicion_pago=?, fecha=?, vencimiento=? WHERE id=?')
            ->execute([$numero, $clientId, $provId, $obraId, $pedidoId, $concepto, $base, $ivaPct, $iva, $total, $formaPago, $condPago, $fecha, $vence, $id]);
        go_audit('finanzas', 'go_facturas', $id, 'editar');
    } else {
        $numero = $dir === 'emitida' ? go_next_number($pdo, 'FAC') : $numeroProv;
        $pdo->prepare("INSERT INTO go_facturas (numero, direccion, client_id, proveedor_id, obra_id, pedido_id, concepto, base, iva_pct, iva, total, forma_pago, condicion_pago, estado, fecha, vencimiento)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'emitida',?,?)")
            ->execute([$numero, $dir, $clientId, $provId, $obraId, $pedidoId, $concepto, $base, $ivaPct, $iva, $total, $formaPago, $condPago, $fecha, $vence]);
        $id = (int)$pdo->lastInsertId();
        go_audit('finanzas', 'go_facturas', $id, 'crear', 'numero', null, $numero);
    }
} catch (Throwable $e) {
    if (stripos($e->getMessage(), 'unique') !== false) {
        return ['ok' => false, 'errors' => ['numero' => 'Ya existe una factura con ese número.'], 'old' => $_POST];
    }
    return ['ok' => false, 'msg' => 'Error al guardar la factura: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: router.php?view=obras_facturas&dir=' . $dir . '&saved=1');
return;
