<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.exportar'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="prospectos-export-' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fputcsv($out, ['id','tipo','nombre','empresa','movil','fijo','email','direccion','provincia','sitio_web','sector','subsector','seccion','estado','lead_score','alta','notas','mensaje'], ',', '"', '\\');
try {
    $rows = $pdo->query("
        SELECT p.id, p.type, p.name, p.company_name, p.mobile_phone, p.landline_phone, p.email,
               p.address, p.province, p.website, s.name AS sector, ss.name AS subsector,
               p.section, p.status, p.lead_score, p.created_at,
               p.notes, p.default_message
        FROM mod_gpc_prospects p
        LEFT JOIN mod_gpc_sectors s  ON s.id  = p.sector_id
        LEFT JOIN mod_gpc_sectors ss ON ss.id = p.subsector_id
        ORDER BY p.id DESC
    ")->fetchAll(PDO::FETCH_NUM) ?: [];
    foreach ($rows as $r) fputcsv($out, $r, ',', '"', '\\');
} catch (Throwable $e) {}
fclose($out);
exit;
