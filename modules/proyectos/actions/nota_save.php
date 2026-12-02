<?php
/**
 * PROYECTOS · actions/nota_save.php — Añade una nota rápida al proyecto
 * (pestaña Notas del detalle). El autor se fija en servidor con
 * pj_current_user_id/name y la fecha en PHP (portabilidad SQLite/MySQL).
 * Audita el alta.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.crear']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$pid  = (int)($_POST['proyecto_id'] ?? 0);
$body = trim((string)($_POST['body'] ?? ''));

if (!pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}
if ($body === '') {
    return ['errors' => ['nota_body' => 'Escribe la nota antes de guardarla.'], 'old' => $_POST];
}

try {
    $pdo->prepare('INSERT INTO pj_notas (proyecto_id, autor_user_id, autor_nombre, body, created_at) VALUES (?,?,?,?,?)')
        ->execute([$pid, pj_current_user_id(), pj_current_user_name(), $body, date('Y-m-d H:i:s')]);
    $notaId = (int)$pdo->lastInsertId();
    pj_audit($pid, 'pj_notas', $notaId, 'crear', 'body', null, mb_substr($body, 0, 120));
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al guardar la nota: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Nota guardada.'];
