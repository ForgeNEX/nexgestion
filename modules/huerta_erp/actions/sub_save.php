<?php
/**
 * Grupo Huerta · Alta/edición de subcontrata (hue_subcontratas): proveedor,
 * tipo de trabajo e importe de contrato. Los hitos de pago se gestionan con
 * sub_hito_save; la evaluación 1-5 con sub_eval.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? hue_fetch('hue_subcontratas', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'La subcontrata no existe.', 'type' => 'error'];

$obraId = $prev ? (int)$prev['obra_id'] : (int)($_POST['obra_id'] ?? 0);
if (!hue_fetch('hue_obras', $obraId)) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$provId  = (int)($_POST['proveedor_id'] ?? ($prev['proveedor_id'] ?? 0));
$trabajo = trim((string)($_POST['tipo_trabajo'] ?? ''));
$importe = hue_dec($_POST['importe'] ?? null) ?? (float)($prev['importe'] ?? 0);
$estado  = (string)($_POST['estado'] ?? ($prev['estado'] ?? 'activa'));
if (!isset(hue_estados_subcontrata()[$estado])) $estado = 'activa';

$errors = [];
if ($provId <= 0 || !hue_fetch('hue_proveedores', $provId)) $errors['proveedor_id'] = 'Selecciona el proveedor.';
if ($trabajo === '') $errors['tipo_trabajo'] = 'Describe el tipo de trabajo contratado.';
if ($importe < 0)    $errors['importe'] = 'Importe no válido.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE hue_subcontratas SET proveedor_id=?, tipo_trabajo=?, importe=?, estado=? WHERE id=?')
            ->execute([$provId, $trabajo, round($importe, 2), $estado, $id]);
        hue_audit('obras', 'hue_subcontratas', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO hue_subcontratas (obra_id, proveedor_id, tipo_trabajo, importe, estado) VALUES (?,?,?,?,?)')
            ->execute([$obraId, $provId, $trabajo, round($importe, 2), $estado]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('obras', 'hue_subcontratas', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la subcontrata: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Subcontrata guardada (' . hue_money($importe) . ').', 'type' => 'success'];
