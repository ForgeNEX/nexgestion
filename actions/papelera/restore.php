<?php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Trash/TrashService.php';

use App\Trash\TrashService;

$trashId = (int) ($_POST['trash_id'] ?? 0);
$service = new TrashService($pdo);

return $service->restore($trashId);
