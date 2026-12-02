<?php
/**
 * NEX Obras · gob_postventa · Añade una entrada al HISTORIAL AUDITABLE de acciones de una
 * incidencia de postventa (gob_incidencia_acciones: quién, qué, cuándo).
 * El historial es de solo-añadir: nunca se editan entradas anteriores.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_postventa_action_bootstrap(__FILE__, ['gobv_postventa_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$accion = trim((string)($_POST['accion'] ?? ''));
$in     = $id > 0 ? gob_fetch('gob_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];
if ($accion === '') return ['errors' => ['accion' => 'Describe la acción realizada.'], 'old' => $_POST];

try {
    $pdo->prepare('INSERT INTO gob_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
        ->execute([$id, $accion, gob_current_user_id() ?: 1]);
    gob_audit('postventa', 'gob_incidencias', $id, 'accion', null, null, $accion);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al registrar la acción: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Acción registrada en el historial de ' . $in['numero'] . '.', 'type' => 'success'];
