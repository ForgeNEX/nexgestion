<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_companias.ver'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/** COMPAÑÍAS · export CSV/Excel/PDF del catálogo. */
require_once __DIR__ . '/../includes/export.php';

cs_require('ver');
$src = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

$where = ['c.deleted_at IS NULL']; $params = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where[] = '(c.name LIKE ? OR c.delegate_name LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
if (($src['act'] ?? '') !== '') $where[] = 'c.is_active = ' . (int)$src['act'];

$st = $pdo->prepare("SELECT c.*,
        (SELECT COUNT(*) FROM cs_polizas p WHERE p.company_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa') AS npol,
        (SELECT COALESCE(SUM(p.premium_annual),0) FROM cs_polizas p WHERE p.company_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa') AS prima
        FROM cs_companies c WHERE " . implode(' AND ', $where) . ' ORDER BY c.name');
$st->execute($params);

$header = ['Compañía', 'CIF', 'Teléfono', 'Email', 'Delegado', 'Tel. delegado', 'Pólizas activas', 'Prima cartera', 'Estado'];
$rows = [];
foreach ($st->fetchAll() as $c) {
    $rows[] = [$c['name'], $c['cif'], $c['phone'], $c['email'], $c['delegate_name'], $c['delegate_phone'],
               (int)$c['npol'], number_format((float)$c['prima'], 2, ',', '.'), $c['is_active'] ? 'Activa' : 'Inactiva'];
}
cs_export_emit($format, 'companias_' . date('Ymd'), $header, $rows, ['title' => 'Compañías aseguradoras', 'orientation' => 'landscape']);
return;
