<?php
/**
 * NEX Obras · gob_seguimientos — Elimina una ETAPA del pipeline (gob_etapas).
 * Bloquea si la etapa tiene oportunidades asociadas (para no dejarlas huérfanas)
 * y exige que quede al menos una etapa. Retorno array JSON.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

try {
    $pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
    if (!$pdo instanceof PDO) return gob_action_respond(['ok' => false, 'msg' => 'Sin conexión a la base de datos.', 'type' => 'error']);
    gobs_etapas_ensure($pdo);

    $id = (int)($_POST['id'] ?? 0);
    $etapa = gob_fetch('gob_etapas', $id);
    if (!$etapa) return gob_action_respond(['ok' => false, 'msg' => 'La etapa no existe.', 'type' => 'error']);

    // Debe quedar al menos una etapa activa.
    $total = (int)$pdo->query("SELECT COUNT(*) FROM gob_etapas WHERE activo = 1")->fetchColumn();
    if ($total <= 1) return gob_action_respond(['ok' => false, 'msg' => 'Debe existir al menos una etapa en el pipeline.', 'type' => 'error']);

    // No permitir borrar una etapa con oportunidades dentro.
    $st = $pdo->prepare("SELECT COUNT(*) FROM gob_oportunidades WHERE etapa = ?");
    $st->execute([$etapa['clave']]);
    $n = (int)$st->fetchColumn();
    if ($n > 0) {
        return gob_action_respond(['ok' => false, 'type' => 'error',
                'msg' => 'No se puede eliminar «' . $etapa['label'] . '»: tiene ' . $n . ' oportunidad(es). Muévelas a otra etapa primero.']);
    }

    $pdo->prepare("DELETE FROM gob_etapas WHERE id = ?")->execute([$id]);
    gob_audit('crm', 'gob_etapas', $id, 'eliminar');
    return gob_action_respond(['ok' => true, 'msg' => 'Etapa eliminada.', 'type' => 'success']);
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error al eliminar la etapa: ' . $e->getMessage(), 'type' => 'error']);
}
