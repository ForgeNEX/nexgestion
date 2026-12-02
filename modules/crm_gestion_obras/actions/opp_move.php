<?php
/**
 * CORECONS · D2 CRM — Drag&drop del KANBAN: mueve una oportunidad de etapa.
 * Valida la etapa destino contra go_etapas_pipeline y actualiza etapa +
 * etapa_desde. Devuelve ['ok'=>true] — la llamada llega por fetch SIN cabecera
 * HX-Request, así que el router lo emite como JSON y el front revierte si !ok.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$id    = (int)($_POST['id'] ?? 0);
$etapa = (string)($_POST['etapa'] ?? '');

$opp = $id > 0 ? go_fetch('go_oportunidades', $id) : null;
if (!$opp) return go_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);
if (!isset(go_etapas_pipeline()[$etapa])) return go_action_respond(['ok' => false, 'msg' => 'Etapa de pipeline no válida.', 'type' => 'error']);
if ($opp['estado'] !== 'abierta') return go_action_respond(['ok' => false, 'msg' => 'Solo pueden moverse oportunidades abiertas.', 'type' => 'error']);
if ($opp['etapa'] === $etapa) return go_action_respond(['ok' => true]);

try {
    $pdo->prepare("UPDATE go_oportunidades SET etapa=?, etapa_desde=" . go_sql_now($pdo) . ", updated_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([$etapa, $id]);
    go_audit('crm', 'go_oportunidades', $id, 'mover', 'etapa', $opp['etapa'], $etapa);
} catch (Throwable $e) {
    return go_action_respond(['ok' => false, 'msg' => 'Error al mover: ' . $e->getMessage(), 'type' => 'error']);
}

return go_action_respond(['ok' => true, 'etapa' => $etapa, 'msg' => 'Movida a ' . go_etapas_pipeline()[$etapa]['label'] . '.']);
