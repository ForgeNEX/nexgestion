<?php
/**
 * PROYECTOS · actions/ia_descartar.php — Descarta un borrador de plan IA
 * (estado → descartado). Acción destructiva confirmada en la UI que la dispara
 * (pjConfirm). Devuelve {ok, draft_id, msg} en JSON para el fetch (pjPost).
 * NUNCA hace echo (el router lo emite).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_ia.crear', 'proyectos_ia.gestionar'], ['POST']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$draftId = (int)($_POST['draft_id'] ?? 0);
if ($draftId <= 0) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Borrador no indicado.'];
}
$row = pj_fetch('pj_ia_drafts', $draftId);
if (!$row) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'El borrador ya no existe.'];
}
if (($row['estado'] ?? '') === 'confirmado') {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Ese borrador ya se convirtió en proyecto; no se puede descartar.'];
}

try {
    $pdo->prepare('UPDATE pj_ia_drafts SET estado = ?, updated_at = ? WHERE id = ?')
        ->execute(['descartado', date('Y-m-d H:i:s'), $draftId]);
    pj_audit(null, 'pj_ia_drafts', $draftId, 'eliminar', 'estado', (string)($row['estado'] ?? ''), 'descartado');
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al descartar el borrador: ' . $e->getMessage()];
}

return ['ok' => true, 'draft_id' => $draftId, 'msg' => 'Borrador descartado.'];
