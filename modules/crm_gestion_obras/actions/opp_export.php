<?php
/**
 * CORECONS · D2 CRM — Export del pipeline de oportunidades (CSV/XLS/PDF)
 * con filtros del listado y periodo. Emite con go_export_emit y return;.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = go_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$ag = (int)($src['ag'] ?? 0);
if ($ag > 0) { $where .= ' AND o.agente_id=?'; $params[] = $ag; $filtros[] = 'Agente: ' . (go_users_options()[$ag] ?? ('#' . $ag)); }
$tipo = (string)($src['tipo'] ?? '');
if (isset(go_tipos_obra()[$tipo])) { $where .= ' AND o.tipo_obra=?'; $params[] = $tipo; $filtros[] = 'Tipo: ' . go_type_label($tipo); }
$imp = go_dec($src['imp'] ?? null);
if ($imp !== null && $imp > 0) { $where .= ' AND o.importe_estimado >= ?'; $params[] = $imp; $filtros[] = 'Importe ≥ ' . go_money($imp); }
$est = (string)($src['est'] ?? '');
if (isset(go_estados_oportunidad()[$est])) { $where .= ' AND o.estado=?'; $params[] = $est; $filtros[] = 'Estado: ' . go_estados_oportunidad()[$est]['label']; }
if ($desde) { $where .= ' AND date(o.created_at) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(o.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT o.*, c.name AS cliente FROM go_oportunidades o LEFT JOIN clients c ON c.id=o.client_id WHERE $where ORDER BY o.estado='abierta' DESC, o.importe_estimado DESC");
$st->execute($params);

$users = go_users_options();
$rows = [];
foreach ($st->fetchAll() as $r) {
    $dias = max(0, (int)floor((time() - (strtotime((string)$r['etapa_desde']) ?: time())) / 86400));
    $rows[] = [
        $r['nombre'],
        (string)($r['cliente'] ?? ''),
        go_type_label($r['tipo_obra']),
        go_money($r['importe_estimado']),
        go_etapas_pipeline()[$r['etapa']]['label'] ?? $r['etapa'],
        $dias . ' días',
        go_estados_oportunidad()[$r['estado']]['label'] ?? $r['estado'],
        (string)($r['motivo_perdida'] ?? ''),
        go_pct($r['prob_cierre'], 0),
        $users[(int)$r['agente_id']] ?? '',
        go_date_es($r['created_at']),
    ];
}

go_export_emit($fmt, 'pipeline_' . date('Ymd'),
    ['Oportunidad', 'Cliente', 'Tipo obra', 'Importe est.', 'Etapa', 'Días en etapa', 'Estado', 'Motivo pérdida', 'Prob.', 'Agente', 'Alta'],
    $rows,
    ['title' => 'Pipeline de ventas · ' . $periodo, 'filters' => implode(' · ', array_merge([$periodo], $filtros)), 'orientation' => 'landscape']);
return;
