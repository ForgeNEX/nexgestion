<?php

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../lib.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/src/Modulos/GestorModulos.php';

$guard = transfers_action_bootstrap($pdo);
if (!$guard['ok']) {
    return $guard;
}
$from = substr(trim((string) ($_GET['start'] ?? $_GET['from'] ?? date('Y-m-d'))), 0, 10);
$to = substr(trim((string) ($_GET['end'] ?? $_GET['to'] ?? date('Y-m-d', strtotime($from . ' +30 day')))), 0, 10);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['events' => transfers_calendar_events($pdo, $from, $to)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
