<?php
declare(strict_types=1);

use App\DataPort\CsvDataPortManager;
use App\DataPort\DataPortRegistry;

/** @var PDO $pdo */
$entity = strtolower(trim((string) ($_GET['entity'] ?? 'clients')));
$meta = DataPortRegistry::entity($entity);
if (!$meta) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Entidad de exportación no registrada.';
    exit;
}

$manager = new CsvDataPortManager($pdo);
$filters = ['search' => (string) ($_GET['search'] ?? '')];
if ($entity === 'clients') {
    $filters['client_type'] = (string) ($_GET['client_type'] ?? 'all');
}
if ($entity === 'prospects') {
    $filters['prospect_type'] = (string) ($_GET['f_type'] ?? '');
    $filters['status'] = (string) ($_GET['f_status'] ?? '');
}
if ($entity === 'tasks') {
    $filters['status'] = (string) ($_GET['status'] ?? '');
}

$export = $manager->export($entity, $filters);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $export['filename'] . '"');

$out = fopen('php://output', 'wb');
if ($out === false) {
    http_response_code(500);
    echo 'No se pudo generar CSV.';
    exit;
}

fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, $export['headers'], ';');
foreach ($export['rows'] as $row) {
    fputcsv($out, $row, ';');
}
fclose($out);
exit;
