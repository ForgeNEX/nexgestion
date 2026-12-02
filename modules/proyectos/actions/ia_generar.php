<?php
/**
 * PROYECTOS · actions/ia_generar.php — ⭐ Genera un plan de proyecto desde texto
 * libre con el motor IA (pj_ai_generar_plan: LLM DeepSeek si hay clave, con
 * fallback heurístico SIEMPRE válido). Guarda el borrador en pj_ia_drafts
 * (estado borrador) y devuelve {ok, draft_id, draft, motor} en JSON para el
 * fetch (pjPost) de la columna izquierda del generador. Devuelve el array —
 * NUNCA hace echo (el router lo emite como JSON).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_ia.crear', 'proyectos_ia.gestionar'], ['POST']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/ai.php';
$pdo = $GLOBALS['pdo'];

$texto = trim((string)($_POST['texto'] ?? $_POST['descripcion'] ?? ''));
if ($texto === '') {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Describe el proyecto que necesitas antes de generar el plan.'];
}
if (mb_strlen($texto) > 4000) $texto = mb_substr($texto, 0, 4000);

// Parámetros opcionales que afinan la generación (el motor también los infiere del texto).
$params = [];
$plazoRaw = trim((string)($_POST['plazo_semanas'] ?? ''));
if ($plazoRaw !== '') {
    $plazo = (float)str_replace(',', '.', $plazoRaw);
    if ($plazo > 0) $params['plazo_semanas'] = $plazo;
}
if ((int)($_POST['devs'] ?? 0) > 0) $params['devs'] = min(50, (int)$_POST['devs']);
if (!empty($_POST['tipo'])) $params['tipo'] = (string)$_POST['tipo'];
if (!empty($_POST['fecha_inicio']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_POST['fecha_inicio'])) {
    $params['fecha_inicio'] = (string)$_POST['fecha_inicio'];
}

try {
    $res = pj_ai_generar_plan($texto, $params);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al generar el plan: ' . $e->getMessage()];
}
if (empty($res['ok']) || empty($res['draft']) || !is_array($res['draft'])) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'No se pudo generar un plan válido. Prueba a describir el proyecto con más detalle.'];
}

$draft = $res['draft'];
$motor = in_array(($draft['motor'] ?? ''), ['llm', 'heuristico'], true) ? (string)$draft['motor'] : 'heuristico';
$now   = date('Y-m-d H:i:s'); // fecha en PHP: portabilidad SQLite/MySQL

$paramsGuardados = $params + ['historial' => ['Generación inicial desde la descripción del usuario.']];

try {
    $pdo->prepare('INSERT INTO pj_ia_drafts (user_id, descripcion, params, draft, estado, motor, created_at, updated_at)
                   VALUES (?,?,?,?,?,?,?,?)')
        ->execute([
            pj_current_user_id() ?: null,
            $texto,
            json_encode($paramsGuardados, JSON_UNESCAPED_UNICODE),
            json_encode($draft, JSON_UNESCAPED_UNICODE),
            'borrador',
            $motor,
            $now, $now,
        ]);
    $draftId = (int)$pdo->lastInsertId();
    pj_audit(null, 'pj_ia_drafts', $draftId, 'crear', 'motor', null, $motor);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al guardar el borrador: ' . $e->getMessage()];
}

return [
    'ok'       => true,
    'draft_id' => $draftId,
    'draft'    => $draft,
    'motor'    => $motor,
    'msg'      => 'Plan generado. Revísalo y ajústalo en la previsualización.',
];
