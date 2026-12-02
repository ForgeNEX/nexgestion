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
$reservation = transfers_reservation($pdo, (int) ($_GET['id'] ?? 0));
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => (bool) $reservation, 'reservation' => $reservation], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
