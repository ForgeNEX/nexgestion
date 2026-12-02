<?php
/**
 * PROYECTOS · actions/baseline_save.php — congela el plan actual del proyecto:
 * pj_baseline_snapshot → INSERT en pj_baselines (nombre del form o
 * "Baseline DD/MM/YYYY") + actualiza pj_proyectos.baseline_id. Audita.
 * Flash "Plan congelado".
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.editar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/plan.php';

$pdo = $GLOBALS['pdo'];
$now = date('Y-m-d H:i:s');
$pid = (int)($_POST['pid'] ?? ($_GET['pid'] ?? 0));

$proyecto = $pid > 0 ? pj_fetch('pj_proyectos', $pid) : null;
if (!$proyecto) {
    return ['ok' => false, 'msg' => 'Proyecto no válido.', 'type' => 'error'];
}

$nombre = trim((string)($_POST['nombre'] ?? ''));
if ($nombre === '') {
    $nombre = 'Baseline ' . date('d/m/Y');
}

$snap = pj_baseline_snapshot($pdo, $pid);
if (empty($snap['tareas'])) {
    return ['ok' => false, 'msg' => 'El proyecto no tiene tareas: no hay plan que congelar.', 'type' => 'error'];
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO pj_baselines (proyecto_id, nombre, snapshot, created_by, created_at) VALUES (?,?,?,?,?)')
        ->execute([$pid, $nombre, json_encode($snap, JSON_UNESCAPED_UNICODE), pj_current_user_id(), $now]);
    $bid = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE pj_proyectos SET baseline_id = ?, updated_at = ? WHERE id = ?')
        ->execute([$bid, $now, $pid]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'msg' => 'Error al guardar la baseline: ' . $e->getMessage(), 'type' => 'error'];
}

pj_audit($pid, 'pj_baselines', $bid, 'crear', 'baseline',
    !empty($proyecto['baseline_id']) ? 'Baseline anterior #' . $proyecto['baseline_id'] : '—',
    $nombre . ' (' . count($snap['tareas']) . ' tareas, ' . count($snap['hitos']) . ' hitos)');

return ['ok' => true, 'type' => 'success', 'baseline_id' => $bid,
        'msg' => 'Plan congelado: «' . $nombre . '» (' . count($snap['tareas']) . ' tareas). Ahora el Gantt compara plan vs real.'];
