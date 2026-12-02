<?php
/**
 * CORECONS · D2 CRM — Elimina una ETAPA del pipeline (go_etapas).
 * Bloquea si la etapa tiene oportunidades asociadas (para no dejarlas huérfanas)
 * y exige que quede al menos una etapa. Retorno array JSON.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../includes/helpers.php';

try {
    $pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
    if (!$pdo instanceof PDO) return go_action_respond(['ok' => false, 'msg' => 'Sin conexión a la base de datos.', 'type' => 'error']);
    go_etapas_ensure($pdo);

    $id = (int)($_POST['id'] ?? 0);
    $etapa = go_fetch('go_etapas', $id);
    if (!$etapa) return go_action_respond(['ok' => false, 'msg' => 'La etapa no existe.', 'type' => 'error']);

    // Debe quedar al menos una etapa activa.
    $total = (int)$pdo->query("SELECT COUNT(*) FROM go_etapas WHERE activo = 1")->fetchColumn();
    if ($total <= 1) return go_action_respond(['ok' => false, 'msg' => 'Debe existir al menos una etapa en el pipeline.', 'type' => 'error']);

    // No permitir borrar una etapa con oportunidades dentro.
    $st = $pdo->prepare("SELECT COUNT(*) FROM go_oportunidades WHERE etapa = ?");
    $st->execute([$etapa['clave']]);
    $n = (int)$st->fetchColumn();
    if ($n > 0) {
        return go_action_respond(['ok' => false, 'type' => 'error',
                'msg' => 'No se puede eliminar «' . $etapa['label'] . '»: tiene ' . $n . ' oportunidad(es). Muévelas a otra etapa primero.']);
    }

    $pdo->prepare("DELETE FROM go_etapas WHERE id = ?")->execute([$id]);
    go_audit('crm', 'go_etapas', $id, 'eliminar');
    return go_action_respond(['ok' => true, 'msg' => 'Etapa eliminada.', 'type' => 'success']);
} catch (Throwable $e) {
    return go_action_respond(['ok' => false, 'msg' => 'Error al eliminar la etapa: ' . $e->getMessage(), 'type' => 'error']);
}
