<?php
/**
 * CORECONS · Reasignación de responsable de una incidencia de POSTVENTA
 * (users.id). Registra la acción en el historial y notifica al nuevo
 * responsable con enlace al detalle.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_postventa.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$resp = (int)($_POST['responsable_id'] ?? 0);
$in   = $id > 0 ? go_fetch('go_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];

$usuarios = go_users_options();
if ($resp > 0 && !isset($usuarios[$resp])) return ['ok' => false, 'msg' => 'El usuario responsable no existe.', 'type' => 'error'];
if ($resp === (int)($in['responsable_id'] ?? 0)) return ['ok' => true, 'msg' => 'El responsable no ha cambiado.', 'type' => 'success'];

$prevNombre  = $in['responsable_id'] ? ($usuarios[(int)$in['responsable_id']] ?? ('#' . $in['responsable_id'])) : 'sin responsable';
$nuevoNombre = $resp > 0 ? $usuarios[$resp] : 'sin responsable';

try {
    $pdo->prepare('UPDATE go_incidencias SET responsable_id = ? WHERE id = ?')->execute([$resp ?: null, $id]);
    $pdo->prepare('INSERT INTO go_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
        ->execute([$id, 'Responsable: ' . $prevNombre . ' → ' . $nuevoNombre, go_current_user_id() ?: 1]);
    go_audit('postventa', 'go_incidencias', $id, 'asignar', 'responsable_id', (string)($in['responsable_id'] ?? ''), (string)$resp);
    if ($resp > 0) {
        go_notify($resp, 'incidencia', 'Incidencia de postventa ' . $in['numero'] . ' asignada',
            (string)$in['titulo'] . ' · ' . go_obra_label((int)$in['obra_id']),
            'router.php?view=obras_postventa_detalle&id=' . $id);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al reasignar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' asignada a ' . $nuevoNombre . '.', 'type' => 'success'];
