<?php
/**
 * gobf_fin_export · Exporta el control financiero por obra (baseline vs coste real,
 * desviación € y %, umbral y estado ok/riesgo/desviada + desglose por categoría).
 * Emite el fichero con gob_export_emit y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_finanzas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
// Motor de desviación = módulo Obras (suggests): degradar si falta.
if (!gob_module_active('gob_obras') || !is_file(__DIR__ . '/../../gob_obras/lib.php')) {
    return ['ok' => false, 'msg' => 'Instala el módulo Obras y proyectos para usar las desviaciones.', 'type' => 'warning'];
}
require_once __DIR__ . '/../../gob_obras/lib.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $etiqueta] = gob_export_period($_POST + $_GET);

$where = '1=1'; $params = [];
if ($desde) { $where .= ' AND date(created_at) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(created_at) <= ?'; $params[] = $hasta; }
$st = $pdo->prepare("SELECT * FROM gob_obras WHERE $where ORDER BY numero");
$st->execute($params);

$estadosDesv = ['ok' => 'En presupuesto', 'riesgo' => 'En riesgo', 'desviada' => 'Desviada'];
$estadosObra = gobo_estados_obra();

$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
    $d   = gobo_desviacion_obra($pdo, $o);
    $cat = gobo_coste_real_obra($pdo, (int)$o['id'])['por_categoria'];
    $rows[] = [
        $o['numero'],
        $o['nombre'],
        $estadosObra[$o['estado']]['label'] ?? $o['estado'],
        gob_money($d['baseline']),
        gob_money($d['real']),
        gob_money($cat['materiales']),
        gob_money($cat['mano_obra']),
        gob_money($cat['subcontratas']),
        gob_money($cat['otros']),
        gob_money($d['desviacion']),
        gob_pct($d['pct']),
        gob_pct($o['umbral_desviacion_pct'], 1),
        $estadosDesv[$d['estado']] ?? $d['estado'],
    ];
}

gob_export_emit($fmt, 'control_financiero_' . $etiqueta,
    ['Nº obra', 'Obra', 'Estado obra', 'Baseline (PEC)', 'Coste real', 'Materiales', 'Mano de obra', 'Subcontratas', 'Otros', 'Desviación €', 'Desviación %', 'Umbral %', 'Estado financiero'],
    $rows, ['title' => 'Control financiero por obra', 'filters' => $etiqueta, 'orientation' => 'landscape']);
return;
