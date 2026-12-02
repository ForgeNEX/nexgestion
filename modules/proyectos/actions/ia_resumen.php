<?php
/**
 * PROYECTOS · actions/ia_resumen.php — Resumen de estado del proyecto en
 * lenguaje natural con datos reales (pj_ai_resumen_estado: motor heurístico
 * con pulido LLM si hay clave). Respuesta JSON para el modal «Resumen IA»
 * de la cabecera del detalle (fetch pjPost SIN cabecera HX-Request).
 * Devuelve el array — NUNCA hace echo (el router lo emite).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.ver']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/ai.php';
$pdo = $GLOBALS['pdo'];

$pid = (int)($_POST['pid'] ?? $_POST['proyecto_id'] ?? $_GET['id'] ?? 0);
if ($pid <= 0 || !pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}

try {
    $r = pj_ai_resumen_estado($pdo, $pid);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al generar el resumen: ' . $e->getMessage()];
}

if (empty($r['ok'])) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($r['texto'] ?? 'No se pudo generar el resumen.')];
}
return ['ok' => true, 'resumen' => (string)$r['texto']];
