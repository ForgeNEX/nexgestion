<?php
/**
 * gobp_pre_export · Exporta el listado de presupuestos (CSV/Excel/PDF) por periodo o por
 * selección de ids. Emite el fichero con gob_export_emit y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuestos.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($v) => $v > 0));

$estados = gobp_estados_presupuesto();

if ($ids) {
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT * FROM gob_presupuestos WHERE id IN ($ph) ORDER BY id DESC");
    $st->execute($ids);
    $etiqueta = 'seleccion';
    $filtros  = count($ids) . ' presupuestos seleccionados';
} else {
    [$desde, $hasta, $etiqueta] = gob_export_period($_POST + $_GET);
    $where = '1=1'; $params = [];
    if ($desde) { $where .= ' AND date(created_at) >= ?'; $params[] = $desde; }
    if ($hasta) { $where .= ' AND date(created_at) <= ?'; $params[] = $hasta; }
    $st = $pdo->prepare("SELECT * FROM gob_presupuestos WHERE $where ORDER BY id DESC");
    $st->execute($params);
    $filtros = $etiqueta;
}

$rows = array_map(function ($r) use ($estados) {
    return [
        $r['numero'],
        gob_client_name((int)$r['client_id']),
        gob_type_label($r['tipo_obra']),
        gob_money($r['pem']),
        gob_money($r['pec']),
        $estados[$r['estado']]['label'] ?? $r['estado'],
        'v' . (int)$r['version'],
        gob_date_es($r['valido_hasta']),
        gob_date_es($r['created_at']),
    ];
}, $st->fetchAll(PDO::FETCH_ASSOC));

gob_export_emit($fmt, 'presupuestos_' . $etiqueta,
    ['Nº', 'Cliente', 'Tipo de obra', 'PEM', 'PEC', 'Estado', 'Versión', 'Válido hasta', 'Fecha'],
    $rows, ['title' => 'Presupuestos IA', 'filters' => $filtros, 'orientation' => 'landscape']);
return;
