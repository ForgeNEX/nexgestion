<?php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Trash/TrashService.php';

use App\Trash\TrashService;

$entityType = strtolower(trim((string) ($_POST['entity_type'] ?? '')));
if ($entityType === 'all') {
    $entityType = '';
}

$fromDate = trim((string) ($_POST['date_from'] ?? ''));
$toDate = trim((string) ($_POST['date_to'] ?? ''));

$service = new TrashService($pdo);
return $service->purgeRange($entityType !== '' ? $entityType : null, $fromDate, $toDate);
