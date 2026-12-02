<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$name      = trim((string)gpc_post('name', ''));
$eventType = trim((string)gpc_post('event_type', ''));
$days      = max(1, (int)gpc_post('days_window', 30));
$minCount  = max(1, (int)gpc_post('min_count', 1));
$points    = (int)gpc_post('points', 0);
if ($name === '' || $eventType === '') return ['ok' => false, 'error' => 'Faltan campos.'];
try {
    $pdo->prepare('INSERT INTO mod_gpc_score_rules (name, event_type, days_window, min_count, points) VALUES (?,?,?,?,?)')
        ->execute([$name, $eventType, $days, $minCount, $points]);
    $_GET['tab'] = 'scoring';
    return ['ok' => true, 'message' => 'Regla de scoring añadida.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'No se pudo guardar: ' . $e->getMessage()]; }
