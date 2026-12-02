<?php
/**
 * gobo_coste_save · Alta/edición de un COSTE MANUAL en el libro de la obra
 * (gob_costes, origen='manual'). Los apuntes automáticos (fichaje, parte,
 * pedido, factura de proveedor, subcontrata) NO se editan aquí: se corrigen en
 * su módulo de origen y el contrato gob_coste_add los mantiene idempotentes.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo      = $GLOBALS['pdo'];
$id       = (int)($_POST['id'] ?? 0);
$obraId   = (int)($_POST['obra_id'] ?? 0);
$cat      = (string)($_POST['categoria'] ?? 'otros');
$concepto = trim((string)($_POST['concepto'] ?? ''));
$importe  = gob_dec($_POST['importe'] ?? null);
$fecha    = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');

$errors = [];
if (!gob_fetch('gob_obras', $obraId)) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];
if (!isset(gob_categorias_coste()[$cat])) $errors['categoria'] = 'Categoría no válida.';
if ($concepto === '') $errors['concepto'] = 'Describe el concepto del coste.';
if ($importe === null || $importe == 0.0) $errors['importe'] = 'Indica un importe distinto de 0 (negativo = abono).';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $errors['fecha'] = 'Fecha no válida (AAAA-MM-DD).';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $prev = gob_fetch('gob_costes', $id);
        if (!$prev || (int)$prev['obra_id'] !== $obraId) return ['ok' => false, 'msg' => 'El apunte no existe.', 'type' => 'error'];
        if ((string)$prev['origen'] !== 'manual') {
            return ['ok' => false, 'msg' => 'Solo se editan apuntes manuales. Los automáticos (' . $prev['origen'] . ') se corrigen en su módulo de origen.', 'type' => 'warning'];
        }
        $pdo->prepare('UPDATE gob_costes SET categoria = ?, concepto = ?, importe = ?, fecha = ? WHERE id = ?')
            ->execute([$cat, $concepto, round((float)$importe, 2), $fecha, $id]);
        gob_audit('obras', 'gob_costes', $id, 'editar', 'importe', $prev['importe'], $importe);
    } else {
        $pdo->prepare("INSERT INTO gob_costes (obra_id, categoria, origen, origen_id, concepto, importe, fecha) VALUES (?,?, 'manual', NULL, ?,?,?)")
            ->execute([$obraId, $cat, $concepto, round((float)$importe, 2), $fecha]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('obras', 'gob_costes', $id, 'crear', 'manual', null, $importe);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el coste: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Coste manual de ' . gob_money($importe) . ' guardado en el libro de la obra.', 'type' => 'success'];
