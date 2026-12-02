<?php
/**
 * NEX Obras · gob_seguimientos — Crea una tarea/recordatorio (gob_opp_tareas)
 * ligada a una oportunidad. CRUD simple del mini-panel de tareas del modal de
 * oportunidad (distinto de gobs_opp_tarea.php, que crea una tarea REAL en el
 * módulo de tareas del core + apunte en el timeline 360 — se mantiene tal cual).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$id     = (int)($_POST['oportunidad_id'] ?? $_POST['id'] ?? 0);
$titulo = trim((string)($_POST['titulo'] ?? ''));
$fecha  = trim((string)($_POST['fecha_limite'] ?? '')) ?: null;

$opp = $id > 0 ? gob_fetch('gob_oportunidades', $id) : null;
if (!$opp) return gob_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);
if ($titulo === '') return gob_action_respond(['ok' => false, 'msg' => 'Indica el título de la tarea.', 'type' => 'error', 'errors' => ['titulo' => 'El título es obligatorio.']]);

try {
    $pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
    gobs_opp_tareas_ensure($pdo);
    $pdo->prepare("INSERT INTO gob_opp_tareas (oportunidad_id, titulo, fecha_limite, completada, created_at) VALUES (?,?,?,0," . gob_sql_now($pdo) . ")")
        ->execute([$id, $titulo, $fecha]);
    $newId = (int)$pdo->lastInsertId();
    gob_audit('crm', 'gob_oportunidades', $id, 'tarea_add', 'titulo', null, $titulo);
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error al crear la tarea: ' . $e->getMessage(), 'type' => 'error']);
}

return gob_action_respond(['ok' => true, 'msg' => 'Tarea añadida.', 'type' => 'success', 'id' => $newId]);
