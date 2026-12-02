<?php
/** NEX Obras · gob_reservas — Export de preventas/reservas (CSV/XLS/PDF) con filtros y periodo. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_reservas_action_bootstrap(__FILE__, ['gobr_preventas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = gob_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = '1=1'; $params = []; $filtros = [];
$est = (string)($src['est'] ?? '');
if (isset(gobr_estados_preventa()[$est])) { $where .= ' AND p.estado=?'; $params[] = $est; $filtros[] = 'Estado: ' . gobr_estados_preventa()[$est]['label']; }
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (c.name LIKE ? OR p.condiciones LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $filtros[] = 'Texto: ' . $q; }
if ($desde) { $where .= ' AND date(p.fecha) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(p.fecha) <= ?'; $params[] = $hasta; }

// gob_oportunidades es de gob_seguimientos: join solo si el hermano está
$hasOpp = gob_table_exists($pdo, 'gob_oportunidades');
$oppCol  = $hasOpp ? 'o.nombre AS oportunidad' : 'NULL AS oportunidad';
$oppJoin = $hasOpp ? 'LEFT JOIN gob_oportunidades o ON o.id = p.oportunidad_id' : '';
$st = $pdo->prepare("SELECT p.*, c.name AS cliente, $oppCol
                       FROM gob_preventas p
                       LEFT JOIN clients c ON c.id = p.client_id
                       $oppJoin
                      WHERE $where ORDER BY date(p.fecha) DESC, p.id DESC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll() as $r) {
    $rows[] = [
        (string)($r['cliente'] ?? ''),
        (string)($r['oportunidad'] ?? ''),
        (string)($r['condiciones'] ?? ''),
        gob_money($r['importe_senal']),
        gob_formas_pago()[$r['forma_pago']]['label'] ?? $r['forma_pago'],
        gobr_estados_preventa()[$r['estado']]['label'] ?? $r['estado'],
        gob_date_es($r['fecha']),
        (int)$r['contrato_generado'] === 1 ? 'Sí' : 'No',
    ];
}

gob_export_emit($fmt, 'preventas_' . date('Ymd'),
    ['Cliente', 'Oportunidad', 'Condiciones', 'Importe señal', 'Forma de pago', 'Estado', 'Fecha', 'Contrato'],
    $rows,
    ['title' => 'Preventas y reservas · ' . $periodo, 'filters' => implode(' · ', array_merge([$periodo], $filtros))]);
return;
