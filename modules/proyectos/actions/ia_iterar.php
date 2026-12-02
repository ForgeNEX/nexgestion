<?php
/**
 * PROYECTOS · actions/ia_iterar.php — Itera un borrador de plan en lenguaje
 * natural (pj_ai_iterar_plan: «añade una fase de pruebas», «acórtalo a 4
 * semanas», «quita X», «añade N desarrolladores», «renombra X a Y», «más
 * detalle en X»). Toma como base el draft editado en cliente (draft_json) si
 * viene — para no perder las ediciones inline — o el guardado en pj_ia_drafts.
 * Al mutar con éxito actualiza el draft y añade la instrucción a params.historial.
 * Devuelve {ok, draft, mensaje} en JSON para el fetch (pjPost). NUNCA hace echo.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_ia.crear', 'proyectos_ia.gestionar'], ['POST']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/ai.php';
$pdo = $GLOBALS['pdo'];

$draftId     = (int)($_POST['draft_id'] ?? 0);
$instruccion = trim((string)($_POST['instruccion'] ?? ''));

if ($draftId <= 0) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'No hay ningún borrador activo que iterar.'];
}
if ($instruccion === '') {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Escribe qué quieres cambiar (por ejemplo: «añade una fase de pruebas»).'];
}
if (mb_strlen($instruccion) > 500) $instruccion = mb_substr($instruccion, 0, 500);

$row = pj_fetch('pj_ia_drafts', $draftId);
if (!$row || ($row['estado'] ?? '') !== 'borrador') {
    return ['ok' => false, 'type' => 'error', 'msg' => 'El borrador no existe o ya no está disponible.'];
}

// Base: el draft editado en cliente (si llega) tiene prioridad para no perder ediciones inline.
$base = null;
$rawCliente = (string)($_POST['draft_json'] ?? '');
if ($rawCliente !== '') {
    $dec = json_decode($rawCliente, true);
    if (is_array($dec)) $base = $dec;
}
if ($base === null) {
    $dec = json_decode((string)($row['draft'] ?? ''), true);
    $base = is_array($dec) ? $dec : [];
}

try {
    $res = pj_ai_iterar_plan($base, $instruccion);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al iterar el plan: ' . $e->getMessage()];
}

$draft   = is_array($res['draft'] ?? null) ? $res['draft'] : $base;
$mensaje = (string)($res['mensaje'] ?? '');

// Si el motor no entendió la instrucción devolvemos el mensaje de ayuda SIN persistir.
if (empty($res['ok'])) {
    return ['ok' => false, 'type' => 'error', 'msg' => $mensaje !== '' ? $mensaje : 'No he podido aplicar esa instrucción.', 'draft' => $draft];
}

$motor = in_array(($draft['motor'] ?? ''), ['llm', 'heuristico'], true) ? (string)$draft['motor'] : (string)($row['motor'] ?? 'heuristico');
$now   = date('Y-m-d H:i:s');

// Historial de iteraciones en params.
$params = json_decode((string)($row['params'] ?? ''), true);
if (!is_array($params)) $params = [];
if (!isset($params['historial']) || !is_array($params['historial'])) $params['historial'] = [];
$params['historial'][] = $instruccion . ($mensaje !== '' ? ' — ' . $mensaje : '');

try {
    $pdo->prepare('UPDATE pj_ia_drafts SET draft = ?, params = ?, motor = ?, updated_at = ? WHERE id = ?')
        ->execute([
            json_encode($draft, JSON_UNESCAPED_UNICODE),
            json_encode($params, JSON_UNESCAPED_UNICODE),
            $motor, $now, $draftId,
        ]);
    pj_audit(null, 'pj_ia_drafts', $draftId, 'editar', 'iteracion', null, mb_substr($instruccion, 0, 120));
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al guardar la iteración: ' . $e->getMessage()];
}

return [
    'ok'      => true,
    'draft'   => $draft,
    'mensaje' => $mensaje !== '' ? $mensaje : 'Plan actualizado.',
    'msg'     => $mensaje !== '' ? $mensaje : 'Plan actualizado.',
];
