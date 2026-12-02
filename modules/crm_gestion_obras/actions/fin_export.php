<?php
/**
 * fin_export · Exporta el control financiero por obra (baseline vs coste real,
 * desviación € y %, umbral y estado ok/riesgo/desviada + desglose por categoría).
 * Emite el fichero con go_export_emit y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_finanzas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/engine.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $etiqueta] = go_export_period($_POST + $_GET);

$where = '1=1'; $params = [];
if ($desde) { $where .= ' AND date(created_at) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(created_at) <= ?'; $params[] = $hasta; }
$st = $pdo->prepare("SELECT * FROM go_obras WHERE $where ORDER BY numero");
$st->execute($params);

$estadosDesv = ['ok' => 'En presupuesto', 'riesgo' => 'En riesgo', 'desviada' => 'Desviada'];
$estadosObra = go_estados_obra();

$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
    $d   = go_desviacion_obra($pdo, $o);
    $cat = go_coste_real_obra($pdo, (int)$o['id'])['por_categoria'];
    $rows[] = [
        $o['numero'],
        $o['nombre'],
        $estadosObra[$o['estado']]['label'] ?? $o['estado'],
        go_money($d['baseline']),
        go_money($d['real']),
        go_money($cat['materiales']),
        go_money($cat['mano_obra']),
        go_money($cat['subcontratas']),
        go_money($cat['otros']),
        go_money($d['desviacion']),
        go_pct($d['pct']),
        go_pct($o['umbral_desviacion_pct'], 1),
        $estadosDesv[$d['estado']] ?? $d['estado'],
    ];
}

go_export_emit($fmt, 'control_financiero_' . $etiqueta,
    ['Nº obra', 'Obra', 'Estado obra', 'Baseline (PEC)', 'Coste real', 'Materiales', 'Mano de obra', 'Subcontratas', 'Otros', 'Desviación €', 'Desviación %', 'Umbral %', 'Estado financiero'],
    $rows, ['title' => 'Control financiero por obra', 'filters' => $etiqueta, 'orientation' => 'landscape']);
return;
