<?php
/**
 * pre_export · Exporta el listado de presupuestos (CSV/Excel/PDF) por periodo o por
 * selección de ids. Emite el fichero con go_export_emit y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_presupuestos.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($v) => $v > 0));

$estados = go_estados_presupuesto();

if ($ids) {
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT * FROM go_presupuestos WHERE id IN ($ph) ORDER BY id DESC");
    $st->execute($ids);
    $etiqueta = 'seleccion';
    $filtros  = count($ids) . ' presupuestos seleccionados';
} else {
    [$desde, $hasta, $etiqueta] = go_export_period($_POST + $_GET);
    $where = '1=1'; $params = [];
    if ($desde) { $where .= ' AND date(created_at) >= ?'; $params[] = $desde; }
    if ($hasta) { $where .= ' AND date(created_at) <= ?'; $params[] = $hasta; }
    $st = $pdo->prepare("SELECT * FROM go_presupuestos WHERE $where ORDER BY id DESC");
    $st->execute($params);
    $filtros = $etiqueta;
}

$rows = array_map(function ($r) use ($estados) {
    return [
        $r['numero'],
        go_client_name((int)$r['client_id']),
        go_type_label($r['tipo_obra']),
        go_money($r['pem']),
        go_money($r['pec']),
        $estados[$r['estado']]['label'] ?? $r['estado'],
        'v' . (int)$r['version'],
        go_date_es($r['valido_hasta']),
        go_date_es($r['created_at']),
    ];
}, $st->fetchAll(PDO::FETCH_ASSOC));

go_export_emit($fmt, 'presupuestos_' . $etiqueta,
    ['Nº', 'Cliente', 'Tipo de obra', 'PEM', 'PEC', 'Estado', 'Versión', 'Válido hasta', 'Fecha'],
    $rows, ['title' => 'Presupuestos IA', 'filters' => $filtros, 'orientation' => 'landscape']);
return;
