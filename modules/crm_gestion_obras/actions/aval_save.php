<?php
/**
 * aval_save · Alta/edición de aval, fianza o garantía bancaria (go_avales).
 * Tipo y estado validados contra catálogo (activo/renovado/liberado), importe
 * > 0, obra opcional y fecha de vencimiento opcional (alimenta el chip de
 * cuenta atrás). Renovar = estado 'renovado' + nueva fecha de vencimiento.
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
$prev = $id > 0 ? go_fetch('go_avales', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'Aval no encontrado.', 'type' => 'error'];

$tipo     = (string)($_POST['tipo'] ?? 'aval');
$concepto = trim((string)($_POST['concepto'] ?? ''));
$entidad  = trim((string)($_POST['entidad'] ?? '')) ?: null;
$importe  = go_dec($_POST['importe'] ?? '');
$obraId   = (int)($_POST['obra_id'] ?? 0) ?: null;
$fVence   = trim((string)($_POST['fecha_vencimiento'] ?? ''));
$estado   = (string)($_POST['estado'] ?? 'activo');

$errors = [];
if (!isset(go_tipos_aval()[$tipo]))          $errors['tipo'] = 'Tipo no válido.';
if (!isset(go_estados_aval()[$estado]))      $errors['estado'] = 'Estado no válido.';
if ($concepto === '')                        $errors['concepto'] = 'Indica el concepto del aval o fianza.';
if ($importe === null || $importe <= 0)      $errors['importe'] = 'El importe debe ser mayor que 0.';
if ($fVence !== '' && !strtotime($fVence))   $errors['fecha_vencimiento'] = 'Fecha de vencimiento no válida.';
if ($obraId && !go_fetch('go_obras', $obraId)) $errors['obra_id'] = 'La obra seleccionada no existe.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

$fVence = $fVence !== '' ? date('Y-m-d', strtotime($fVence)) : null;

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE go_avales SET tipo=?, concepto=?, entidad=?, importe=?, obra_id=?, fecha_vencimiento=?, estado=? WHERE id=?')
            ->execute([$tipo, $concepto, $entidad, $importe, $obraId, $fVence, $estado, $id]);
        if ($prev['estado'] !== $estado) {
            go_audit('finanzas', 'go_avales', $id, 'estado', 'estado', $prev['estado'], $estado);
        }
        go_audit('finanzas', 'go_avales', $id, 'editar');
        $msg = 'Aval/fianza actualizado.';
    } else {
        $pdo->prepare('INSERT INTO go_avales (tipo, concepto, entidad, importe, obra_id, fecha_vencimiento, estado) VALUES (?,?,?,?,?,?,?)')
            ->execute([$tipo, $concepto, $entidad, $importe, $obraId, $fVence, $estado]);
        $id = (int)$pdo->lastInsertId();
        go_audit('finanzas', 'go_avales', $id, 'crear');
        $msg = go_tipos_aval()[$tipo]['label'] . ' de ' . go_money($importe) . ' registrado.';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $msg, 'type' => 'success', 'id' => $id];
