<?php
/**
 * fin_export · Exporta el control financiero por obra (baseline vs coste real,
 * desviación € y %, umbral y estado ok/riesgo/desviada + desglose por categoría).
 * Emite el fichero con hue_export_emit y hace return; (no array).
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_finanzas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/engine.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $etiqueta] = hue_export_period($_POST + $_GET);

$where = '1=1'; $params = [];
if ($desde) { $where .= ' AND date(created_at) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(created_at) <= ?'; $params[] = $hasta; }
$st = $pdo->prepare("SELECT * FROM hue_obras WHERE $where ORDER BY numero");
$st->execute($params);

$estadosDesv = ['ok' => 'En presupuesto', 'riesgo' => 'En riesgo', 'desviada' => 'Desviada'];
$estadosObra = hue_estados_obra();

$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
    $d   = hue_desviacion_obra($pdo, $o);
    $cat = hue_coste_real_obra($pdo, (int)$o['id'])['por_categoria'];
    $rows[] = [
        $o['numero'],
        $o['nombre'],
        $estadosObra[$o['estado']]['label'] ?? $o['estado'],
        hue_money($d['baseline']),
        hue_money($d['real']),
        hue_money($cat['materiales']),
        hue_money($cat['mano_obra']),
        hue_money($cat['subcontratas']),
        hue_money($cat['otros']),
        hue_money($d['desviacion']),
        hue_pct($d['pct']),
        hue_pct($o['umbral_desviacion_pct'], 1),
        $estadosDesv[$d['estado']] ?? $d['estado'],
    ];
}

hue_export_emit($fmt, 'control_financiero_' . $etiqueta,
    ['Nº obra', 'Obra', 'Estado obra', 'Baseline (PEC)', 'Coste real', 'Materiales', 'Mano de obra', 'Subcontratas', 'Otros', 'Desviación €', 'Desviación %', 'Umbral %', 'Estado financiero'],
    $rows, ['title' => 'Control financiero por obra', 'filters' => $etiqueta, 'orientation' => 'landscape']);
return;
