<?php
/**
 * CORECONS · Acción masiva sobre incidencias de POSTVENTA seleccionadas.
 *   op=estado  → cambia el estado (resuelta/cerrada fijan fecha_resolucion)
 *   op=asignar → reasigna responsable (con notificación)
 * Solo toca filas con ambito='postventa'; registra cada cambio en el historial.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_postventa.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
$op  = (string)($_POST['op'] ?? 'estado');
if (!$ids) return ['ok' => false, 'msg' => 'No hay incidencias seleccionadas.', 'type' => 'error'];

$uid = go_current_user_id() ?: 1;
$n = 0;

try {
    if ($op === 'estado') {
        $estado = (string)($_POST['estado'] ?? '');
        if (!isset(go_estados_incidencia()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
        foreach ($ids as $iid) {
            $in = go_fetch('go_incidencias', $iid);
            if (!$in || $in['ambito'] !== 'postventa' || $in['estado'] === $estado) continue;
            $resolucion = in_array($estado, ['resuelta', 'cerrada'], true) ? ($in['fecha_resolucion'] ?: date('Y-m-d')) : null;
            $pdo->prepare('UPDATE go_incidencias SET estado = ?, fecha_resolucion = ? WHERE id = ?')->execute([$estado, $resolucion, $iid]);
            $pdo->prepare('INSERT INTO go_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
                ->execute([$iid, 'Estado (masivo): ' . (go_estados_incidencia()[$in['estado']]['label'] ?? $in['estado']) . ' → ' . go_estados_incidencia()[$estado]['label'], $uid]);
            go_audit('postventa', 'go_incidencias', $iid, 'cambiar_estado', 'estado', $in['estado'], $estado);
            $n++;
        }
        return ['ok' => true, 'msg' => $n . ' incidencia(s) → ' . go_estados_incidencia()[$estado]['label'] . '.', 'type' => 'success'];
    }

    if ($op === 'asignar') {
        $resp = (int)($_POST['responsable_id'] ?? 0);
        $usuarios = go_users_options();
        if ($resp <= 0 || !isset($usuarios[$resp])) return ['ok' => false, 'msg' => 'Elige un responsable válido.', 'type' => 'error'];
        foreach ($ids as $iid) {
            $in = go_fetch('go_incidencias', $iid);
            if (!$in || $in['ambito'] !== 'postventa' || (int)($in['responsable_id'] ?? 0) === $resp) continue;
            $pdo->prepare('UPDATE go_incidencias SET responsable_id = ? WHERE id = ?')->execute([$resp, $iid]);
            $pdo->prepare('INSERT INTO go_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
                ->execute([$iid, 'Responsable (masivo) → ' . $usuarios[$resp], $uid]);
            go_audit('postventa', 'go_incidencias', $iid, 'asignar', 'responsable_id', (string)($in['responsable_id'] ?? ''), (string)$resp);
            go_notify($resp, 'incidencia', 'Incidencia de postventa ' . $in['numero'] . ' asignada',
                (string)$in['titulo'], 'router.php?view=obras_postventa_detalle&id=' . $iid);
            $n++;
        }
        return ['ok' => true, 'msg' => $n . ' incidencia(s) asignadas a ' . $usuarios[$resp] . '.', 'type' => 'success'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error en la operación masiva: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => false, 'msg' => 'Operación masiva no soportada: ' . $op, 'type' => 'error'];
