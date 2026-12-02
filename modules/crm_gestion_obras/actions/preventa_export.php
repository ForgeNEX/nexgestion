<?php
/** CORECONS · D2 CRM — Export de preventas/reservas (CSV/XLS/PDF) con filtros y periodo. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_preventas.exportar'], ['GET', 'POST']);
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
$est = (string)($src['est'] ?? '');
if (isset(go_estados_preventa()[$est])) { $where .= ' AND p.estado=?'; $params[] = $est; $filtros[] = 'Estado: ' . go_estados_preventa()[$est]['label']; }
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (c.name LIKE ? OR p.condiciones LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $filtros[] = 'Texto: ' . $q; }
if ($desde) { $where .= ' AND date(p.fecha) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(p.fecha) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT p.*, c.name AS cliente, o.nombre AS oportunidad
                       FROM go_preventas p
                       LEFT JOIN clients c ON c.id = p.client_id
                       LEFT JOIN go_oportunidades o ON o.id = p.oportunidad_id
                      WHERE $where ORDER BY date(p.fecha) DESC, p.id DESC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll() as $r) {
    $rows[] = [
        (string)($r['cliente'] ?? ''),
        (string)($r['oportunidad'] ?? ''),
        (string)($r['condiciones'] ?? ''),
        go_money($r['importe_senal']),
        go_formas_pago()[$r['forma_pago']]['label'] ?? $r['forma_pago'],
        go_estados_preventa()[$r['estado']]['label'] ?? $r['estado'],
        go_date_es($r['fecha']),
        (int)$r['contrato_generado'] === 1 ? 'Sí' : 'No',
    ];
}

go_export_emit($fmt, 'preventas_' . date('Ymd'),
    ['Cliente', 'Oportunidad', 'Condiciones', 'Importe señal', 'Forma de pago', 'Estado', 'Fecha', 'Contrato'],
    $rows,
    ['title' => 'Preventas y reservas · ' . $periodo, 'filters' => implode(' · ', array_merge([$periodo], $filtros))]);
return;
