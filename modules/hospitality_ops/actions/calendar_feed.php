<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_calendario.ver', 'hospitality_ops_estancias.ver'], ['GET']);
if (!$guard['ok']) {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode([
        'events' => [],
        'error' => (string) ($guard['error'] ?? 'No se pudo cargar el calendario.'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$fromInput = trim((string) ($_GET['start'] ?? $_GET['from'] ?? date('Y-m-d')));
$toInput = trim((string) ($_GET['end'] ?? $_GET['to'] ?? ''));
$from = substr($fromInput, 0, 10);
$to = substr($toInput, 0, 10);
if (!hos_parse_date($from)) {
    $from = date('Y-m-d');
}
if (!hos_parse_date($to) || $to <= $from) {
    $to = date('Y-m-d', strtotime($from . ' +30 day'));
}
$propertyId = hos_primary_property_id($pdo);
$payload = hos_fetch_calendar_data($pdo, $from, $to, $propertyId);

header('Content-Type: application/json; charset=utf-8');
echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
