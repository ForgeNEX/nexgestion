<?php
/**
 * gobo_coste_delete · Elimina un apunte MANUAL del libro de costes. Los apuntes
 * automáticos no se borran aquí (se revierten desde su módulo de origen:
 * despagar hito, desmarcar recepción, eliminar fichaje…).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$c   = gob_fetch('gob_costes', $id);
if (!$c) return ['ok' => false, 'msg' => 'El apunte no existe.', 'type' => 'error'];
if ((string)$c['origen'] !== 'manual') {
    return ['ok' => false, 'msg' => 'Este apunte lo generó «' . $c['origen'] . '»: revierte la operación en su módulo de origen para eliminarlo.', 'type' => 'warning'];
}

try {
    $pdo->prepare('DELETE FROM gob_costes WHERE id = ?')->execute([$id]);
    gob_audit('obras', 'gob_costes', $id, 'eliminar', 'manual', $c['importe'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Apunte manual de ' . gob_money($c['importe']) . ' eliminado.', 'type' => 'success'];
