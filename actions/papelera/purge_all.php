<?php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Trash/TrashService.php';

use App\Trash\TrashService;

$entityType = strtolower(trim((string) ($_POST['entity_type'] ?? '')));
if ($entityType === 'all') {
    $entityType = '';
}

$service = new TrashService($pdo);
return $service->purgeAll($entityType !== '' ? $entityType : null);
