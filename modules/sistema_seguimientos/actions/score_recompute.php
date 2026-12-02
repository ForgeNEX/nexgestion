<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Recalcula el lead score.
 *   GET ?cron=1   → batch hasta 500 prospectos. Devuelve JSON.
 *   POST id=N     → solo ese prospecto.
 *   POST sin id   → batch desde UI con flash + render tab=scoring.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$id = (int)gpc_post('id', 0);
$cron = (string)($_GET['cron'] ?? '') === '1';

if ($id > 0) {
    $r = gpc_recalculate_lead_score($pdo, $id);
    if ($cron) { header('Content-Type: application/json'); echo json_encode(['ok'=>true]+$r); exit; }
    return ['ok' => true, 'message' => 'Recalculado · ' . $r['old'] . ' → ' . $r['new'] . ' (' . $r['total'] . ' pts).'];
}

$stats = gpc_score_recompute_batch($pdo, 500);
if ($cron) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true] + $stats);
    exit;
}
$_GET['tab'] = 'scoring';
return [
    'ok' => true,
    'message' => 'Recalculados ' . $stats['processed'] . ' prospectos · ' . $stats['changed'] . ' con cambio de score.',
];
