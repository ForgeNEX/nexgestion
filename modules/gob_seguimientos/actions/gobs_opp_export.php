<?php
/**
 * NEX Obras · gob_seguimientos — Export del pipeline de oportunidades (CSV/XLS/PDF)
 * con filtros del listado y periodo. Emite con gob_export_emit y return;.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = gob_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$pipe = (string)($src['pipe'] ?? '');
if (isset(gobs_tipos_pipeline()[$pipe])) { $where .= ' AND o.tipo_pipeline=?'; $params[] = $pipe; $filtros[] = 'Pipeline: ' . gobs_tipos_pipeline()[$pipe]['label']; }
$ag = (int)($src['ag'] ?? 0);
if ($ag > 0) { $where .= ' AND o.agente_id=?'; $params[] = $ag; $filtros[] = 'Agente: ' . (gob_users_options()[$ag] ?? ('#' . $ag)); }
$tipo = (string)($src['tipo'] ?? '');
if (isset(gob_tipos_obra()[$tipo])) { $where .= ' AND o.tipo_obra=?'; $params[] = $tipo; $filtros[] = 'Tipo: ' . gob_type_label($tipo); }
$imp = gob_dec($src['imp'] ?? null);
if ($imp !== null && $imp > 0) { $where .= ' AND o.importe_estimado >= ?'; $params[] = $imp; $filtros[] = 'Importe ≥ ' . gob_money($imp); }
$est = (string)($src['est'] ?? '');
if (isset(gobs_estados_oportunidad()[$est])) { $where .= ' AND o.estado=?'; $params[] = $est; $filtros[] = 'Estado: ' . gobs_estados_oportunidad()[$est]['label']; }
if ($desde) { $where .= ' AND date(o.created_at) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(o.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT o.*, c.name AS cliente FROM gob_oportunidades o LEFT JOIN clients c ON c.id=o.client_id WHERE $where ORDER BY o.estado='abierta' DESC, o.importe_estimado DESC");
$st->execute($params);

$users = gob_users_options();
$rows = [];
foreach ($st->fetchAll() as $r) {
    $dias = max(0, (int)floor((time() - (strtotime((string)$r['etapa_desde']) ?: time())) / 86400));
    $rows[] = [
        $r['nombre'],
        (string)($r['cliente'] ?? ''),
        gob_type_label($r['tipo_obra']),
        gob_money($r['importe_estimado']),
        gobs_etapas_pipeline()[$r['etapa']]['label'] ?? $r['etapa'],
        $dias . ' días',
        gobs_estados_oportunidad()[$r['estado']]['label'] ?? $r['estado'],
        $r['motivo_perdida'] ? gobs_motivo_perdida_label((string)$r['motivo_perdida']) : '',
        (string)($r['motivo_perdida_detalle'] ?? ''),
        gob_pct($r['prob_cierre'], 0),
        $users[(int)$r['agente_id']] ?? '',
        gob_date_es($r['created_at']),
    ];
}

gob_export_emit($fmt, 'pipeline_' . date('Ymd'),
    ['Oportunidad', 'Cliente', 'Tipo obra', 'Importe est.', 'Etapa', 'Días en etapa', 'Estado', 'Motivo pérdida', 'Detalle pérdida', 'Prob.', 'Agente', 'Alta'],
    $rows,
    ['title' => 'Pipeline de ventas · ' . $periodo, 'filters' => implode(' · ', array_merge([$periodo], $filtros)), 'orientation' => 'landscape']);
return;
