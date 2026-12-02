<?php
/**
 * CORECONS · Añade una entrada al HISTORIAL AUDITABLE de acciones de una
 * incidencia de postventa (go_incidencia_acciones: quién, qué, cuándo).
 * El historial es de solo-añadir: nunca se editan entradas anteriores.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_postventa_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$accion = trim((string)($_POST['accion'] ?? ''));
$in     = $id > 0 ? go_fetch('go_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];
if ($accion === '') return ['errors' => ['accion' => 'Describe la acción realizada.'], 'old' => $_POST];

try {
    $pdo->prepare('INSERT INTO go_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
        ->execute([$id, $accion, go_current_user_id() ?: 1]);
    go_audit('postventa', 'go_incidencias', $id, 'accion', null, null, $accion);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al registrar la acción: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Acción registrada en el historial de ' . $in['numero'] . '.', 'type' => 'success'];
