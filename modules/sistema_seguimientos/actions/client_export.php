<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_clients.exportar'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="clientes-export-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['id','nombre','empresa','email','telefono','sector','alta'], ',', '"', '\\');
try {
    $rows = $pdo->query("
        SELECT c.id, c.name, c.company, c.email, c.phone, s.name AS sector, c.registered_at
        FROM mod_gpc_clients c
        LEFT JOIN mod_gpc_sectors s ON s.id = c.sector_id
        ORDER BY c.id DESC
    ")->fetchAll(PDO::FETCH_NUM) ?: [];
    foreach ($rows as $r) fputcsv($out, $r, ',', '"', '\\');
} catch (Throwable $e) {}
fclose($out);
exit;
