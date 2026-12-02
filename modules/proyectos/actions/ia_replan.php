<?php
/**
 * PROYECTOS · actions/ia_replan.php — sugerencias de re-planificación IA.
 * Devuelve el array de pj_ai_sugerir_replan($pdo,$pid) tal cual (el router lo
 * emite como JSON para los fetch sin HX-Request). NO persiste nada.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.editar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/ai.php';

$pdo = $GLOBALS['pdo'];
$pid = (int)($_POST['pid'] ?? ($_GET['pid'] ?? 0));

if ($pid <= 0 || !pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'msg' => 'Proyecto no válido.', 'type' => 'error', 'sugerencias' => []];
}

return pj_ai_sugerir_replan($pdo, $pid);
