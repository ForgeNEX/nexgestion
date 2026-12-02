<?php
/**
 * PROYECTOS · actions/revision_ia.php — Borrador de acta generado con datos
 * reales del proyecto (pj_ai_acta_revision). Respuesta JSON para fetch: el
 * botón «Borrador IA» de la pestaña Revisiones rellena el textarea del acta.
 * La acción devuelve el array — NUNCA hace echo (el router lo emite).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.editar']);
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
    $r = pj_ai_acta_revision($pdo, $pid);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al generar el borrador: ' . $e->getMessage()];
}

if (empty($r['ok'])) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($r['texto'] ?? 'No se pudo generar el borrador.')];
}
return ['ok' => true, 'acta' => (string)$r['texto']];
