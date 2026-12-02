<?php
/**
 * CORECONS · D2 CRM — Export de leads (CSV/XLS/PDF) con los filtros del listado
 * y periodo (go_export_period). Emite el fichero con go_export_emit y return;.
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
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (l.nombre LIKE ? OR l.empresa LIKE ? OR l.email LIKE ? OR l.telefono LIKE ? OR l.zona LIKE ?)'; for ($i = 0; $i < 5; $i++) $params[] = "%$q%"; $filtros[] = 'Texto: ' . $q; }
$canal = (string)($src['canal'] ?? '');
if (isset(go_canales_lead()[$canal])) { $where .= ' AND l.canal=?'; $params[] = $canal; $filtros[] = 'Canal: ' . go_canales_lead()[$canal]['label']; }
$tipo = (string)($src['tipo'] ?? '');
if (isset(go_tipos_obra()[$tipo])) { $where .= ' AND l.tipo_proyecto=?'; $params[] = $tipo; $filtros[] = 'Tipo: ' . go_type_label($tipo); }
$clas = (string)($src['clas'] ?? '');
if (isset(go_clasificaciones_lead()[$clas])) { $where .= ' AND l.clasificacion=?'; $params[] = $clas; $filtros[] = 'Clasificación: ' . go_clasificaciones_lead()[$clas]['label']; }
$est = (string)($src['est'] ?? '');
if (isset(go_estados_lead()[$est])) { $where .= ' AND l.estado=?'; $params[] = $est; $filtros[] = 'Estado: ' . go_estados_lead()[$est]['label']; }
$ag = (int)($src['ag'] ?? 0);
if ($ag > 0) { $where .= ' AND l.agente_id=?'; $params[] = $ag; $filtros[] = 'Agente: ' . (go_users_options()[$ag] ?? ('#' . $ag)); }
if ($desde) { $where .= ' AND date(l.created_at) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(l.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT l.* FROM go_leads l WHERE $where ORDER BY l.created_at DESC, l.id DESC");
$st->execute($params);

$users = go_users_options();
$rows = [];
foreach ($st->fetchAll() as $r) {
    $rows[] = [
        $r['nombre'], (string)($r['empresa'] ?? ''), (string)($r['telefono'] ?? ''), (string)($r['email'] ?? ''),
        go_canales_lead()[$r['canal']]['label'] ?? $r['canal'],
        go_type_label($r['tipo_proyecto']),
        (string)($r['zona'] ?? ''),
        go_money($r['presupuesto_estimado']),
        go_clasificaciones_lead()[$r['clasificacion']]['label'] ?? $r['clasificacion'],
        (int)$r['score'],
        go_pct($r['prob_cierre'], 0),
        go_estados_lead()[$r['estado']]['label'] ?? $r['estado'],
        $users[(int)$r['agente_id']] ?? '',
        go_date_es($r['created_at']),
    ];
}

go_export_emit($fmt, 'leads_' . date('Ymd'),
    ['Nombre', 'Empresa', 'Teléfono', 'Email', 'Canal', 'Tipo proyecto', 'Zona', 'Presupuesto est.', 'Clasificación IA', 'Score', 'Prob. cierre', 'Estado', 'Agente', 'Alta'],
    $rows,
    ['title' => 'Leads · ' . $periodo, 'filters' => implode(' · ', array_merge([$periodo], $filtros)), 'orientation' => 'landscape']);
return;
