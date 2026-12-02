<?php
/**
 * PROYECTOS · actions/ia_chat.php — Asistente conversacional del proyecto
 * (pj_ai_chat: intents por patrón sobre datos reales — hitos, vencidas, carga,
 * riesgos, bloqueos, horas, fin estimado — honesto si no entiende; LLM si hay
 * clave). Respuesta JSON para el chat Alpine del detalle (fetch SIN
 * HX-Request). Devuelve el array — NUNCA hace echo.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.ver']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/ai.php';
$pdo = $GLOBALS['pdo'];

$pid      = (int)($_POST['pid'] ?? $_POST['proyecto_id'] ?? $_GET['id'] ?? 0);
$pregunta = trim((string)($_POST['pregunta'] ?? ''));

if ($pid <= 0 || !pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}
if ($pregunta === '') {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Escribe una pregunta sobre el proyecto.'];
}

try {
    $r = pj_ai_chat($pdo, $pid, $pregunta);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error del asistente: ' . $e->getMessage()];
}

return ['ok' => (bool)($r['ok'] ?? false), 'respuesta' => (string)($r['respuesta'] ?? 'Sin respuesta.')];
