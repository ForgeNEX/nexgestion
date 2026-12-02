<?php
/**
 * NEX Obras · gob_obras · Alta/edición de subcontrata (gob_subcontratas): proveedor,
 * tipo de trabajo e importe de contrato. Los hitos de pago se gestionan con
 * sub_hito_save; la evaluación 1-5 con sub_eval.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? gob_fetch('gob_subcontratas', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'La subcontrata no existe.', 'type' => 'error'];

$obraId = $prev ? (int)$prev['obra_id'] : (int)($_POST['obra_id'] ?? 0);
if (!gob_fetch('gob_obras', $obraId)) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$provId  = (int)($_POST['proveedor_id'] ?? ($prev['proveedor_id'] ?? 0));
$trabajo = trim((string)($_POST['tipo_trabajo'] ?? ''));
$importe = gob_dec($_POST['importe'] ?? null) ?? (float)($prev['importe'] ?? 0);
$estado  = (string)($_POST['estado'] ?? ($prev['estado'] ?? 'activa'));
if (!isset(gobo_estados_subcontrata()[$estado])) $estado = 'activa';

$errors = [];
if (gob_table_exists($pdo, 'gob_proveedores')) { // módulo Compras presente: validar contra su maestro
    if ($provId <= 0 || !gob_fetch('gob_proveedores', $provId)) $errors['proveedor_id'] = 'Selecciona el proveedor.';
} else {
    $provId = max(0, $provId); // sin Compras: subcontrata sin proveedor ligado (0)
}
if ($trabajo === '') $errors['tipo_trabajo'] = 'Describe el tipo de trabajo contratado.';
if ($importe < 0)    $errors['importe'] = 'Importe no válido.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE gob_subcontratas SET proveedor_id=?, tipo_trabajo=?, importe=?, estado=? WHERE id=?')
            ->execute([$provId, $trabajo, round($importe, 2), $estado, $id]);
        gob_audit('obras', 'gob_subcontratas', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO gob_subcontratas (obra_id, proveedor_id, tipo_trabajo, importe, estado) VALUES (?,?,?,?,?)')
            ->execute([$obraId, $provId, $trabajo, round($importe, 2), $estado]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('obras', 'gob_subcontratas', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la subcontrata: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Subcontrata guardada (' . gob_money($importe) . ').', 'type' => 'success'];
