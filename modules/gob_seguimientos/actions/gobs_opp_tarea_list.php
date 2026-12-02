<?php
/**
 * NEX Obras · gob_seguimientos — Lista las tareas/recordatorios (gob_opp_tareas)
 * de una oportunidad. Usado por el modal de edición de oportunidad para pintar
 * el mini-panel de tareas al abrir. Devuelve JSON {ok, rows:[...]}.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.ver'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$id = (int)($_POST['oportunidad_id'] ?? $_POST['id'] ?? 0);
$opp = $id > 0 ? gob_fetch('gob_oportunidades', $id) : null;
if (!$opp) return gob_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);

try {
    $pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
    gobs_opp_tareas_ensure($pdo);
    $st = $pdo->prepare("SELECT id, titulo, fecha_limite, completada FROM gob_opp_tareas WHERE oportunidad_id = ? ORDER BY completada ASC, fecha_limite IS NULL, fecha_limite ASC, id DESC");
    $st->execute([$id]);
    $rows = array_map(function ($r) {
        return ['id' => (int)$r['id'], 'titulo' => (string)$r['titulo'], 'fecha_limite' => (string)($r['fecha_limite'] ?? ''), 'completada' => (bool)$r['completada']];
    }, $st->fetchAll(PDO::FETCH_ASSOC));
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error al listar tareas: ' . $e->getMessage(), 'type' => 'error']);
}

return gob_action_respond(['ok' => true, 'rows' => $rows]);
