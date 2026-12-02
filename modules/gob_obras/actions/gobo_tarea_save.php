<?php
/**
 * NEX Obras · gob_obras · Alta/edición de tarea de obra (gob_tareas): título, descripción,
 * responsable (gob_trabajadores), prioridad, fecha límite, recursos.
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
$prev = $id > 0 ? gob_fetch('gob_tareas', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];

$obraId = $prev ? (int)$prev['obra_id'] : (int)($_POST['obra_id'] ?? 0);
if (!gob_fetch('gob_obras', $obraId)) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$titulo = trim((string)($_POST['titulo'] ?? ''));
$desc   = trim((string)($_POST['descripcion'] ?? '')) ?: null;
$resp   = (int)($_POST['responsable_id'] ?? 0) ?: null;
$prio   = (string)($_POST['prioridad'] ?? 'media');
if (!isset(gobo_prioridades()[$prio])) $prio = 'media';
$limite = trim((string)($_POST['fecha_limite'] ?? '')) ?: null;
$estado = (string)($_POST['estado'] ?? ($prev['estado'] ?? 'pendiente'));
if (!isset(gobo_estados_tarea()[$estado])) $estado = 'pendiente';
$rec    = trim((string)($_POST['recursos'] ?? '')) ?: null;

if ($titulo === '') return ['ok' => false, 'errors' => ['titulo' => 'El título es obligatorio.'], 'old' => $_POST];
if ($resp !== null && !gob_fetch('gob_trabajadores', $resp)) $resp = null; // sin RRHH gob_fetch devuelve null → sin responsable

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE gob_tareas SET titulo=?, descripcion=?, responsable_id=?, prioridad=?, fecha_limite=?, estado=?, recursos=? WHERE id=?')
            ->execute([$titulo, $desc, $resp, $prio, $limite, $estado, $rec, $id]);
        gob_audit('obras', 'gob_tareas', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO gob_tareas (obra_id, titulo, descripcion, responsable_id, prioridad, fecha_limite, estado, recursos) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$obraId, $titulo, $desc, $resp, $prio, $limite, $estado, $rec]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('obras', 'gob_tareas', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la tarea: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Tarea «' . $titulo . '» guardada.', 'type' => 'success'];
