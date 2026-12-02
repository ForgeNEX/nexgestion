<?php
/**
 * PROYECTOS · actions/dependencia_save.php — añade la dependencia
 * tarea_id → depende_de_id. Valida con pj_dependencia_valida (error claro si
 * crearía un ciclo). Insert idempotente portable (SELECT previo, sin
 * INSERT OR IGNORE). Audita con acción 'dependencia'.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.editar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/plan.php';

$pdo    = $GLOBALS['pdo'];
$tareaId  = (int)($_POST['tarea_id'] ?? 0);
$dependeId = (int)($_POST['depende_de_id'] ?? 0);

$t = $tareaId > 0 ? pj_fetch('pj_tareas', $tareaId) : null;
$d = $dependeId > 0 ? pj_fetch('pj_tareas', $dependeId) : null;
if (!$t || !$d) {
    return ['ok' => false, 'msg' => 'Tarea o predecesora inexistente.', 'type' => 'error'];
}
$pid = (int)$t['proyecto_id'];
if ((int)$d['proyecto_id'] !== $pid) {
    return ['ok' => false, 'msg' => 'Ambas tareas deben pertenecer al mismo proyecto.', 'type' => 'error'];
}
if (!pj_dependencia_valida($pdo, $pid, $tareaId, $dependeId)) {
    return ['ok' => false, 'type' => 'error',
            'msg' => 'La dependencia «' . $t['titulo'] . '» → «' . $d['titulo'] . '» crearía un ciclo (o no es válida).'];
}

try {
    $st = $pdo->prepare('SELECT 1 FROM pj_dependencias WHERE tarea_id = ? AND depende_de_id = ?');
    $st->execute([$tareaId, $dependeId]);
    if ($st->fetchColumn()) {
        return ['ok' => true, 'msg' => 'La dependencia ya existía.'];
    }
    $pdo->prepare('INSERT INTO pj_dependencias (proyecto_id, tarea_id, depende_de_id) VALUES (?,?,?)')
        ->execute([$pid, $tareaId, $dependeId]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la dependencia: ' . $e->getMessage(), 'type' => 'error'];
}

pj_audit($pid, 'pj_tareas', $tareaId, 'dependencia', 'depende_de', null, '«' . $d['titulo'] . '» (#' . $dependeId . ')');

return ['ok' => true, 'type' => 'success',
        'msg' => '«' . $t['titulo'] . '» ahora espera a «' . $d['titulo'] . '».'];
