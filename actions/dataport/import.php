<?php
declare(strict_types=1);

use App\DataPort\CsvDataPortManager;
use App\DataPort\DataPortRegistry;

/** @var PDO $pdo */
$entity = strtolower(trim((string) ($_GET['entity'] ?? $_POST['entity'] ?? 'clients')));
$meta = DataPortRegistry::entity($entity);

if (!$meta) {
    $results = [
        'success' => 0,
        'updated' => 0,
        'skipped' => 0,
        'errors' => ['Entidad de importación no registrada en DataPort.'],
        'files' => [],
    ];
    return $results;
}

$upload = $_FILES['file'] ?? null;
if (!is_array($upload)) {
    $results = [
        'success' => 0,
        'updated' => 0,
        'skipped' => 0,
        'errors' => ['Debes adjuntar un archivo CSV.'],
        'files' => [],
    ];
    return $results;
}

$manager = new CsvDataPortManager($pdo);
$results = $manager->import($entity, $upload, [
    'truncate_existing' => (int) ($_POST['truncate_existing'] ?? 0),
    'dry_run' => (int) ($_POST['dry_run'] ?? 0),
]);

return $results;
