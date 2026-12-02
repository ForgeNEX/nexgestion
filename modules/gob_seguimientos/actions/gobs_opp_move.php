<?php
/**
 * NEX Obras · gob_seguimientos — Drag&drop del KANBAN: mueve una oportunidad de etapa.
 * Valida la etapa destino contra gobs_etapas_pipeline y actualiza etapa +
 * etapa_desde. Devuelve ['ok'=>true] — la llamada llega por fetch SIN cabecera
 * HX-Request, así que el router lo emite como JSON y el front revierte si !ok.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id    = (int)($_POST['id'] ?? 0);
$etapa = (string)($_POST['etapa'] ?? '');

$opp = $id > 0 ? gob_fetch('gob_oportunidades', $id) : null;
if (!$opp) return gob_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);
if (!isset(gobs_etapas_pipeline()[$etapa])) return gob_action_respond(['ok' => false, 'msg' => 'Etapa de pipeline no válida.', 'type' => 'error']);
if ($opp['estado'] !== 'abierta') return gob_action_respond(['ok' => false, 'msg' => 'Solo pueden moverse oportunidades abiertas.', 'type' => 'error']);
if ($opp['etapa'] === $etapa) return gob_action_respond(['ok' => true]);

try {
    $pdo->prepare("UPDATE gob_oportunidades SET etapa=?, etapa_desde=" . gob_sql_now($pdo) . ", updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$etapa, $id]);
    gob_audit('crm', 'gob_oportunidades', $id, 'mover', 'etapa', $opp['etapa'], $etapa);
    // Historial real de movimientos de etapa: base de datos del funnel de conversión.
    gobs_etapa_historial_ensure($pdo);
    $pdo->prepare("INSERT INTO gob_etapa_historial (oportunidad_id, etapa_anterior, etapa_nueva, fecha) VALUES (?,?,?," . gob_sql_now($pdo) . ")")
        ->execute([$id, $opp['etapa'], $etapa]);
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error al mover: ' . $e->getMessage(), 'type' => 'error']);
}

return gob_action_respond(['ok' => true, 'etapa' => $etapa, 'msg' => 'Movida a ' . gobs_etapas_pipeline()[$etapa]['label'] . '.']);
