<?php
/**
 * gobf_tes_export · Exporta los movimientos de tesorería (CSV/Excel/PDF) por
 * periodo (sobre la fecha prevista) respetando filtros de tipo/estado/búsqueda.
 * Se exportan los movimientos (lo que filtra la vista); los avales tienen su
 * propia sección en pantalla. Emite con gob_export_emit y return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_tesoreria.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $etiqueta] = gob_export_period($_POST + $_GET);

$where = '1=1'; $params = []; $filtros = [$etiqueta];

$tipo = (string)($_POST['tipo'] ?? $_GET['tipo'] ?? '');
if (isset(gobf_tipos_tesoreria()[$tipo])) {
    $where .= ' AND t.tipo = ?'; $params[] = $tipo;
    $filtros[] = 'Tipo: ' . gobf_tipos_tesoreria()[$tipo]['label'];
}
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if (isset(gobf_estados_tesoreria()[$est])) {
    $where .= ' AND t.estado = ?'; $params[] = $est;
    $filtros[] = 'Estado: ' . gobf_estados_tesoreria()[$est]['label'];
}
$q = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (t.concepto LIKE ? OR f.numero LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $filtros[] = '“' . $q . '”';
}
if ($desde) { $where .= ' AND date(t.fecha_prevista) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(t.fecha_prevista) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT t.*, f.numero AS factura_numero
                     FROM gob_tesoreria t
                     LEFT JOIN gob_facturas f ON f.id = t.factura_id
                     WHERE $where ORDER BY t.fecha_prevista DESC, t.id DESC");
$st->execute($params);

$tipos = gobf_tipos_tesoreria();
$ests  = gobf_estados_tesoreria();

$rows = array_map(function ($r) use ($tipos, $ests) {
    // Signo del flujo: los pagos restan, cobros y depósitos suman
    $neto = ($r['tipo'] === 'pago' ? -1 : 1) * (float)$r['importe'];
    return [
        $tipos[$r['tipo']]['label'] ?? $r['tipo'],
        $r['concepto'],
        gob_money($r['importe']),
        gob_money($neto),
        gob_date_es($r['fecha_prevista']),
        $r['fecha_real'] ? gob_date_es($r['fecha_real']) : '—',
        $ests[$r['estado']]['label'] ?? $r['estado'],
        $r['obra_id'] ? gob_obra_label((int)$r['obra_id']) : '—',
        $r['factura_numero'] ?: '—',
    ];
}, $st->fetchAll(PDO::FETCH_ASSOC));

gob_export_emit($fmt, 'tesoreria_' . $etiqueta,
    ['Tipo', 'Concepto', 'Importe', 'Flujo neto', 'Fecha prevista', 'Fecha real', 'Estado', 'Obra', 'Factura'],
    $rows, ['title' => 'Movimientos de tesorería', 'filters' => implode(' · ', $filtros), 'orientation' => 'landscape']);
return;
