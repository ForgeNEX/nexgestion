<?php
/** facp_save · Alta/edición de factura de proveedor (hue_facturas recibida).
 *  Nº del proveedor único, base + IVA → total calculados en servidor, condición
 *  de pago validada y vencimiento auto (a entrega/hito → fecha; 30/60 días →
 *  fecha + plazo) si se deja vacío. Las pagadas no se editan (tesorería y coste
 *  ya registrados). */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_facturas_proveedor.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$numero = trim((string)($_POST['numero'] ?? ''));
$provId = (int)($_POST['proveedor_id'] ?? 0);
$base   = hue_dec($_POST['base'] ?? '');
$fecha  = trim((string)($_POST['fecha'] ?? ''));

$errors = [];
if ($numero === '') $errors['numero'] = 'Indica el nº de factura del proveedor.';
if ($provId <= 0 || !hue_fetch('hue_proveedores', $provId)) $errors['proveedor_id'] = 'Elige un proveedor.';
if ($base === null || $base <= 0) $errors['base'] = 'Indica la base imponible (> 0).';
if ($fecha === '' || !strtotime($fecha)) $errors['fecha'] = 'Indica una fecha válida.';
if ($numero !== '') {
    $st = $pdo->prepare('SELECT id FROM hue_facturas WHERE numero = ? AND id != ?');
    $st->execute([$numero, $id]);
    if ($st->fetchColumn()) $errors['numero'] = 'Ya existe una factura con ese número.';
}
if ($errors) return ['errors' => $errors, 'old' => $_POST];

if ($id > 0) {
    $fac = hue_fetch('hue_facturas', $id);
    if (!$fac || $fac['direccion'] !== 'recibida') return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
    if ($fac['estado'] === 'pagada') return ['ok' => false, 'msg' => 'Una factura pagada no se edita (tesorería y coste ya registrados).', 'type' => 'error'];
}

$obraId = (int)($_POST['obra_id'] ?? 0);
if ($obraId > 0 && !hue_fetch('hue_obras', $obraId)) $obraId = 0;
$pedId = (int)($_POST['pedido_id'] ?? 0);
if ($pedId > 0 && !hue_fetch('hue_pedidos', $pedId)) $pedId = 0;

$ivaPct = (float)($_POST['iva_pct'] ?? 21);
if (!in_array($ivaPct, [0.0, 10.0, 21.0], true)) $ivaPct = 21.0;
$base  = round((float)$base, 2);
$iva   = round($base * $ivaPct / 100, 2);
$total = round($base + $iva, 2);

$cond = (string)($_POST['condicion_pago'] ?? '30_dias');
if (!isset(hue_condiciones_pago()[$cond])) $cond = '30_dias';

// Vencimiento: explícito o derivado de la condición de pago
$venc = trim((string)($_POST['vencimiento'] ?? ''));
if ($venc !== '' && !strtotime($venc)) $venc = '';
if ($venc === '') {
    $dias = $cond === '60_dias' ? 60 : ($cond === '30_dias' ? 30 : 0);
    $venc = date('Y-m-d', strtotime($fecha . ' +' . $dias . ' days'));
}

$concepto = trim((string)($_POST['concepto'] ?? '')) ?: null;

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE hue_facturas SET numero=?, proveedor_id=?, obra_id=?, pedido_id=?, concepto=?, base=?, iva_pct=?, iva=?, total=?, condicion_pago=?, fecha=?, vencimiento=? WHERE id=?')
            ->execute([$numero, $provId, $obraId ?: null, $pedId ?: null, $concepto, $base, $ivaPct, $iva, $total, $cond, $fecha, $venc, $id]);
        hue_audit('compras', 'hue_facturas', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO hue_facturas (numero, direccion, proveedor_id, obra_id, pedido_id, concepto, base, iva_pct, iva, total, condicion_pago, estado, fecha, vencimiento)
                       VALUES (?, 'recibida', ?, ?, ?, ?, ?, ?, ?, ?, ?, 'emitida', ?, ?)")
            ->execute([$numero, $provId, $obraId ?: null, $pedId ?: null, $concepto, $base, $ivaPct, $iva, $total, $cond, $fecha, $venc]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('compras', 'hue_facturas', $id, 'crear', 'numero', null, $numero);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'id' => $id, 'msg' => 'Factura registrada (' . hue_money($total) . ').', 'type' => 'success'];
