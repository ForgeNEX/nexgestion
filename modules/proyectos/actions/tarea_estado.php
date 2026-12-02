<?php
/**
 * PROYECTOS · actions/tarea_estado.php — cambio de estado de tarea(s).
 * Soporta bulk: 'ids' con ids separados por coma (o 'id' individual).
 * hecho → avance=100 + completada_at (PHP) + recálculo del padre. Audita cada
 * cambio. Devuelve array flash (HX re-render) o JSON ok (fetch sin HX-Request,
 * el router lo emite como JSON).
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.editar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/plan.php';

$pdo    = $GLOBALS['pdo'];
$now    = date('Y-m-d H:i:s');
$estado = (string)($_POST['estado'] ?? '');
if (!isset(pj_estados_tarea()[$estado])) {
    return ['ok' => false, 'msg' => 'Estado de tarea no válido.', 'type' => 'error'];
}

$idsRaw = (string)($_POST['ids'] ?? '');
$ids = $idsRaw !== ''
    ? array_values(array_unique(array_filter(array_map('intval', explode(',', $idsRaw)))))
    : array_filter([(int)($_POST['id'] ?? 0)]);
if (!$ids) {
    return ['ok' => false, 'msg' => 'No se ha indicado ninguna tarea.', 'type' => 'error'];
}

$cambiadas = 0;
$padres = [];
try {
    foreach ($ids as $tid) {
        $t = pj_fetch('pj_tareas', $tid);
        if (!$t || $t['estado'] === $estado) { continue; }
        if ($estado === 'hecho') {
            $pdo->prepare('UPDATE pj_tareas SET estado=?, avance=100, completada_at=?, updated_at=? WHERE id=?')
                ->execute([$estado, $now, $now, $tid]);
        } else {
            $pdo->prepare('UPDATE pj_tareas SET estado=?, completada_at=NULL, updated_at=? WHERE id=?')
                ->execute([$estado, $now, $tid]);
        }
        pj_audit((int)$t['proyecto_id'], 'pj_tareas', $tid, 'estado', 'estado', $t['estado'], $estado);
        if (!empty($t['parent_id'])) { $padres[(int)$t['parent_id']] = true; }
        $cambiadas++;
    }
    foreach (array_keys($padres) as $padreId) {
        pj_recalc_avance_tarea($pdo, $padreId);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

$label = pj_estados_tarea()[$estado]['label'];
return ['ok' => true, 'type' => 'success', 'estado' => $estado, 'cambiadas' => $cambiadas,
        'msg' => $cambiadas === 1
            ? 'Tarea marcada como «' . $label . '».'
            : $cambiadas . ' tareas marcadas como «' . $label . '».'];
