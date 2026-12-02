<?php
/**
 * NEX Obras · gob_postventa · Reasignación de responsable de una incidencia de POSTVENTA
 * (users.id). Registra la acción en el historial y notifica al nuevo
 * responsable con enlace al detalle.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_postventa_action_bootstrap(__FILE__, ['gobv_postventa.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$resp = (int)($_POST['responsable_id'] ?? 0);
$in   = $id > 0 ? gob_fetch('gob_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];

$usuarios = gob_users_options();
if ($resp > 0 && !isset($usuarios[$resp])) return ['ok' => false, 'msg' => 'El usuario responsable no existe.', 'type' => 'error'];
if ($resp === (int)($in['responsable_id'] ?? 0)) return ['ok' => true, 'msg' => 'El responsable no ha cambiado.', 'type' => 'success'];

$prevNombre  = $in['responsable_id'] ? ($usuarios[(int)$in['responsable_id']] ?? ('#' . $in['responsable_id'])) : 'sin responsable';
$nuevoNombre = $resp > 0 ? $usuarios[$resp] : 'sin responsable';

try {
    $pdo->prepare('UPDATE gob_incidencias SET responsable_id = ? WHERE id = ?')->execute([$resp ?: null, $id]);
    $pdo->prepare('INSERT INTO gob_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
        ->execute([$id, 'Responsable: ' . $prevNombre . ' → ' . $nuevoNombre, gob_current_user_id() ?: 1]);
    gob_audit('postventa', 'gob_incidencias', $id, 'asignar', 'responsable_id', (string)($in['responsable_id'] ?? ''), (string)$resp);
    if ($resp > 0) {
        gob_notify($resp, 'incidencia', 'Incidencia de postventa ' . $in['numero'] . ' asignada',
            (string)$in['titulo'] . ' · ' . gob_obra_label((int)$in['obra_id']),
            'router.php?view=gobv_postventa_detalle&id=' . $id);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al reasignar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' asignada a ' . $nuevoNombre . '.', 'type' => 'success'];
